<?php

namespace App\Jobs;

use App\Models\Alert;
use App\Models\AlertDeliveryLog;
use App\Models\NotificationChannel;
use App\Services\Notifications\LineFlexBuilder;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class DispatchAlertNotificationsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const AGGREGATION_BUCKET_KEY = 'netra:alert_agg:pending_ids';
    public const AGGREGATION_LOCK_KEY = 'netra:alert_agg:scheduled';

    /**
     * @param  array<int>  $explicitAlertIds
     */
    public function __construct(
        public readonly string $eventType = 'triggered',
        public readonly array $explicitAlertIds = [],
        public readonly ?string $downtimeText = null
    ) {}

    public function handle(LineFlexBuilder $flexBuilder): void
    {
        if ($this->eventType === 'triggered') {
            $ids = $this->drainPendingTriggeredAlertIds();
            if (empty($ids)) {
                return;
            }

            $alerts = Alert::query()
                ->whereIn('id', $ids)
                ->whereIn('status', ['open', 'acknowledged'])
                ->orderByRaw("CASE WHEN severity = 'critical' THEN 0 ELSE 1 END")
                ->get();

            if ($alerts->isEmpty()) {
                return;
            }

            $this->routeTriggeredAlerts($alerts, $flexBuilder);
            return;
        }

        if ($this->eventType === 'resolved' && ! empty($this->explicitAlertIds)) {
            $alerts = Alert::query()->whereIn('id', $this->explicitAlertIds)->get();
            foreach ($alerts as $alert) {
                $this->routeResolvedAlert($alert, $this->downtimeText ?? 'ไม่ทราบระยะเวลา', $flexBuilder);
            }
        }
    }

    /**
     * @return array<int>
     */
    private function drainPendingTriggeredAlertIds(): array
    {
        $bucketIds = Cache::pull(self::AGGREGATION_BUCKET_KEY, []);
        Cache::forget(self::AGGREGATION_LOCK_KEY);

        $merged = array_unique(array_merge(
            is_array($bucketIds) ? $bucketIds : [],
            $this->explicitAlertIds
        ));

        return array_values(array_map('intval', $merged));
    }

    /**
     * @param  Collection<int, Alert>  $alerts
     */
    private function routeTriggeredAlerts(Collection $alerts, LineFlexBuilder $flexBuilder): void
    {
        $channels = NotificationChannel::query()->where('is_active', true)->get();

        foreach ($channels as $channel) {
            $allowedSeverities = is_array($channel->severities) ? $channel->severities : ['critical', 'warning'];

            // Filter alerts eligible for this channel (Severity, Quiet Hours, Per-Fingerprint Cooldown)
            $eligible = collect();

            foreach ($alerts as $alert) {
                if (! in_array($alert->severity, $allowedSeverities, true)) {
                    continue;
                }

                // 1. Quiet Hours check
                if ($this->shouldSkipForQuietHours($channel, $alert->severity)) {
                    AlertDeliveryLog::create([
                        'alert_id' => $alert->id,
                        'channel_id' => $channel->id,
                        'event_type' => 'triggered',
                        'target_id' => null,
                        'retry_key' => (string) Str::uuid(),
                        'status' => 'skipped_quiet',
                        'error_message' => 'Skipped due to channel Quiet Hours configuration.',
                        'sent_at' => now(),
                    ]);
                    continue;
                }

                // 2. Per-Fingerprint Cooldown check (Spec Section 9.2.4 #2)
                $cdKey = $this->cooldownKey($channel->id, $alert->fingerprint);
                if (Cache::has($cdKey)) {
                    AlertDeliveryLog::create([
                        'alert_id' => $alert->id,
                        'channel_id' => $channel->id,
                        'event_type' => 'triggered',
                        'target_id' => null,
                        'retry_key' => (string) Str::uuid(),
                        'status' => 'skipped_cooldown',
                        'error_message' => "Skipped within {$channel->cooldown_minutes}m cooldown window.",
                        'sent_at' => now(),
                    ]);
                    continue;
                }

                $eligible->push($alert);
            }

            if ($eligible->isEmpty()) {
                continue;
            }

            // Lock cooldown for all eligible alerts & mark last_notified_at
            $ttlSeconds = max(1, (int) $channel->cooldown_minutes) * 60;
            foreach ($eligible as $alert) {
                Cache::put($this->cooldownKey($channel->id, $alert->fingerprint), true, $ttlSeconds);
                $alert->update(['last_notified_at' => now()]);
            }

            // Anti-Storm Guard (Spec Section 9.2.4 #1): >= 2 simultaneous alerts => 1 Summary Flex Message!
            if ($eligible->count() >= 2) {
                $flex = $flexBuilder->buildSummaryAlert($eligible);
                $this->deliverToChannel($channel, $flex, 'summary', $eligible->first()->id);
            } else {
                /** @var Alert $single */
                $single = $eligible->first();
                $flex = $flexBuilder->buildTriggeredAlert($single);
                $this->deliverToChannel($channel, $flex, 'triggered', $single->id);
            }
        }
    }

    private function routeResolvedAlert(Alert $alert, string $downtimeText, LineFlexBuilder $flexBuilder): void
    {
        $channels = NotificationChannel::query()
            ->where('is_active', true)
            ->where('notify_on_resolved', true)
            ->get();

        foreach ($channels as $channel) {
            $allowedSeverities = is_array($channel->severities) ? $channel->severities : ['critical', 'warning'];
            if (! in_array($alert->severity, $allowedSeverities, true)) {
                continue;
            }

            if ($this->shouldSkipForQuietHours($channel, $alert->severity)) {
                continue;
            }

            // Clear active cooldown so future re-occurrences can notify immediately
            Cache::forget($this->cooldownKey($channel->id, $alert->fingerprint));

            $flex = $flexBuilder->buildResolvedAlert($alert, $downtimeText);
            $this->deliverToChannel($channel, $flex, 'resolved', $alert->id);
        }
    }

    private function deliverToChannel(
        NotificationChannel $channel,
        array $flexMessage,
        string $eventType,
        ?int $alertId
    ): void {
        $config = $channel->getDecryptedConfig();

        if ($channel->driver === 'line_messaging') {
            $targets = $config['target_ids'] ?? [];
            if (is_string($targets)) {
                $targets = array_filter(array_map('trim', explode(',', $targets)));
            }
            if (empty($targets) && config('netra.line.default_target_id')) {
                $targets = [(string) config('netra.line.default_target_id')];
            }

            // Spec Section 9.2.1: Iterate Push per targetId because multicast does NOT support groupId
            foreach ($targets as $targetId) {
                $targetId = trim((string) $targetId);
                if ($targetId === '') {
                    continue;
                }
                SendLineAlertJob::dispatch(
                    $channel->id,
                    $targetId,
                    $flexMessage,
                    $eventType,
                    $alertId
                );
            }
            return;
        }

        if ($channel->driver === 'webhook' && ! empty($config['webhook_url'])) {
            $retryKey = (string) Str::uuid();
            try {
                $resp = Http::timeout(8)->post((string) $config['webhook_url'], [
                    'event_type' => $eventType,
                    'alert_id' => $alertId,
                    'text' => $flexMessage['altText'] ?? 'Netra Alert',
                    'flex' => $flexMessage,
                ]);
                AlertDeliveryLog::create([
                    'alert_id' => $alertId,
                    'channel_id' => $channel->id,
                    'event_type' => $eventType,
                    'target_id' => (string) $config['webhook_url'],
                    'retry_key' => $retryKey,
                    'status' => $resp->successful() ? 'sent' : 'failed',
                    'http_status' => $resp->status(),
                    'error_message' => $resp->successful() ? null : substr($resp->body(), 0, 300),
                    'sent_at' => now(),
                ]);
            } catch (Throwable $e) {
                AlertDeliveryLog::create([
                    'alert_id' => $alertId,
                    'channel_id' => $channel->id,
                    'event_type' => $eventType,
                    'target_id' => (string) $config['webhook_url'],
                    'retry_key' => $retryKey,
                    'status' => 'failed',
                    'error_message' => $e->getMessage(),
                    'sent_at' => now(),
                ]);
            }
        }
    }

    public function shouldSkipForQuietHours(NotificationChannel $channel, string $severity): bool
    {
        if (! $channel->quiet_hours_start || ! $channel->quiet_hours_end) {
            return false;
        }

        if ($severity === 'critical' && $channel->bypass_quiet_for_critical) {
            return false;
        }

        $tz = (string) config('app.timezone', 'Asia/Bangkok');
        $now = Carbon::now($tz);
        $currentHm = $now->format('H:i');
        $startHm = substr((string) $channel->quiet_hours_start, 0, 5);
        $endHm = substr((string) $channel->quiet_hours_end, 0, 5);

        // Overnight range (e.g. 22:00 -> 07:00)
        if ($startHm > $endHm) {
            return $currentHm >= $startHm || $currentHm < $endHm;
        }

        return $currentHm >= $startHm && $currentHm < $endHm;
    }

    private function cooldownKey(int $channelId, string $fingerprint): string
    {
        return "netra:alert_cd:{$channelId}:{$fingerprint}";
    }
}
