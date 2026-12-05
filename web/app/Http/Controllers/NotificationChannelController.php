<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Webhooks\LineWebhookController;
use App\Jobs\SendLineAlertJob;
use App\Models\AlertDeliveryLog;
use App\Models\NotificationChannel;
use App\Services\Notifications\LineFlexBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class NotificationChannelController extends Controller
{
    public function index(): Response
    {
        $channels = NotificationChannel::query()
            ->orderBy('id')
            ->get()
            ->map(function (NotificationChannel $ch) {
                $cfg = $ch->getDecryptedConfig();
                $targets = $cfg['target_ids'] ?? [];

                return [
                    'id' => $ch->id,
                    'name' => $ch->name,
                    'driver' => $ch->driver,
                    'has_access_token' => ! empty($cfg['channel_access_token']),
                    'has_channel_secret' => ! empty($cfg['channel_secret']),
                    'target_ids' => is_array($targets) ? array_values($targets) : [],
                    'webhook_url' => $cfg['webhook_url'] ?? '',
                    'severities' => $ch->severities ?? ['critical', 'warning'],
                    'notify_on_resolved' => (bool) $ch->notify_on_resolved,
                    'cooldown_minutes' => (int) $ch->cooldown_minutes,
                    'quiet_hours_start' => $ch->quiet_hours_start ? substr((string) $ch->quiet_hours_start, 0, 5) : '',
                    'quiet_hours_end' => $ch->quiet_hours_end ? substr((string) $ch->quiet_hours_end, 0, 5) : '',
                    'bypass_quiet_for_critical' => (bool) $ch->bypass_quiet_for_critical,
                    'is_active' => (bool) $ch->is_active,
                ];
            });

        $startOfMonth = now()->startOfMonth();
        $monthlySent = AlertDeliveryLog::query()
            ->where('sent_at', '>=', $startOfMonth)
            ->where('status', 'sent')
            ->count();

        $monthlySkipped = AlertDeliveryLog::query()
            ->where('sent_at', '>=', $startOfMonth)
            ->whereIn('status', ['skipped_cooldown', 'skipped_quiet'])
            ->count();

        $monthlyFailed = AlertDeliveryLog::query()
            ->where('sent_at', '>=', $startOfMonth)
            ->where('status', 'failed')
            ->count();

        $discoveredMap = Cache::get(LineWebhookController::DISCOVERED_TARGETS_CACHE_KEY, []);
        $discoveredTargets = is_array($discoveredMap) ? array_values($discoveredMap) : [];

        return Inertia::render('Settings/Notifications', [
            'channels' => $channels,
            'quotaStats' => [
                'month_label' => now()->timezone(config('app.timezone', 'Asia/Bangkok'))->format('F Y'),
                'sent_count' => $monthlySent,
                'saved_by_guard_count' => $monthlySkipped,
                'failed_count' => $monthlyFailed,
            ],
            'discoveredTargets' => $discoveredTargets,
            'lineWebhookUrl' => rtrim((string) config('app.url', 'http://localhost:8000'), '/').'/api/webhooks/line',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateChannel($request, isUpdate: false);

        $channel = new NotificationChannel([
            'name' => $data['name'],
            'driver' => $data['driver'],
            'severities' => $data['severities'],
            'notify_on_resolved' => (bool) ($data['notify_on_resolved'] ?? true),
            'cooldown_minutes' => (int) $data['cooldown_minutes'],
            'quiet_hours_start' => ($data['quiet_hours_start'] ?? null) ?: null,
            'quiet_hours_end' => ($data['quiet_hours_end'] ?? null) ?: null,
            'bypass_quiet_for_critical' => (bool) ($data['bypass_quiet_for_critical'] ?? true),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        $channel->setConfig($this->buildChannelConfig($data, []));
        $channel->save();

        return redirect()->route('settings.notifications')
            ->with('success', "เพิ่มช่องทางแจ้งเตือน {$channel->name} เรียบร้อยแล้ว");
    }

    public function update(Request $request, NotificationChannel $channel): RedirectResponse
    {
        $data = $this->validateChannel($request, isUpdate: true);
        $existingConfig = $channel->getDecryptedConfig();

        $channel->fill([
            'name' => $data['name'],
            'driver' => $data['driver'],
            'severities' => $data['severities'],
            'notify_on_resolved' => (bool) ($data['notify_on_resolved'] ?? true),
            'cooldown_minutes' => (int) $data['cooldown_minutes'],
            'quiet_hours_start' => ($data['quiet_hours_start'] ?? null) ?: null,
            'quiet_hours_end' => ($data['quiet_hours_end'] ?? null) ?: null,
            'bypass_quiet_for_critical' => (bool) ($data['bypass_quiet_for_critical'] ?? true),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        $channel->setConfig($this->buildChannelConfig($data, $existingConfig));
        $channel->save();

        return redirect()->route('settings.notifications')
            ->with('success', "บันทึกการตั้งค่า {$channel->name} เรียบร้อยแล้ว");
    }

    public function destroy(NotificationChannel $channel): RedirectResponse
    {
        $name = $channel->name;
        $channel->delete();

        return redirect()->route('settings.notifications')
            ->with('success', "ลบช่องทาง {$name} เรียบร้อยแล้ว");
    }

    public function sendTest(NotificationChannel $channel, LineFlexBuilder $flexBuilder): JsonResponse
    {
        $flex = $flexBuilder->buildTestMessage($channel);
        $cfg = $channel->getDecryptedConfig();

        if ($channel->driver === 'line_messaging') {
            $targets = $cfg['target_ids'] ?? [];
            $firstTarget = is_array($targets) && count($targets) > 0 ? (string) $targets[0] : '';
            if ($firstTarget === '') {
                return response()->json([
                    'ok' => false,
                    'message' => 'กรุณาระบุ LINE Group ID หรือ User ID อย่างน้อย 1 รายการก่อนทดสอบ',
                ], 422);
            }

            $retryKey = (string) Str::uuid();
            try {
                SendLineAlertJob::dispatchSync(
                    $channel->id,
                    $firstTarget,
                    $flex,
                    'test',
                    null,
                    $retryKey
                );
            } catch (Throwable) {
                // Retryable exception logged in alert_delivery_logs; inspect row below
            }

            $log = AlertDeliveryLog::query()
                ->where('channel_id', $channel->id)
                ->where('retry_key', $retryKey)
                ->first();

            $ok = $log && $log->status === 'sent';
            return response()->json([
                'ok' => $ok,
                'message' => $ok
                    ? "ส่งข้อความทดสอบ LINE Flex ไปยัง {$firstTarget} สำเร็จ!"
                    : ('ส่งข้อความไม่สำเร็จ: '.($log?->error_message ?? 'Unknown error')),
                'http_status' => $log?->http_status,
                'request_id' => $log?->provider_request_id,
            ]);
        }

        if ($channel->driver === 'webhook' && ! empty($cfg['webhook_url'])) {
            $retryKey = (string) Str::uuid();
            try {
                $resp = Http::timeout(8)->post((string) $cfg['webhook_url'], [
                    'event_type' => 'test',
                    'text' => $flex['altText'],
                    'flex' => $flex,
                ]);
                AlertDeliveryLog::create([
                    'channel_id' => $channel->id,
                    'event_type' => 'test',
                    'target_id' => (string) $cfg['webhook_url'],
                    'retry_key' => $retryKey,
                    'status' => $resp->successful() ? 'sent' : 'failed',
                    'http_status' => $resp->status(),
                    'sent_at' => now(),
                ]);

                return response()->json([
                    'ok' => $resp->successful(),
                    'message' => $resp->successful() ? 'ส่ง Webhook ทดสอบสำเร็จ!' : "Webhook ตอบกลับ HTTP {$resp->status()}",
                ]);
            } catch (Throwable $e) {
                return response()->json([
                    'ok' => false,
                    'message' => 'ส่ง Webhook ไม่สำเร็จ: '.$e->getMessage(),
                ]);
            }
        }

        return response()->json([
            'ok' => false,
            'message' => 'ช่องทางนี้ยังตั้งค่าไม่ครบถ้วน',
        ], 422);
    }

    private function validateChannel(Request $request, bool $isUpdate): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'driver' => ['required', Rule::in(['line_messaging', 'webhook'])],
            'channel_access_token' => [$isUpdate ? 'nullable' : 'required_if:driver,line_messaging', 'nullable', 'string'],
            'channel_secret' => ['nullable', 'string', 'max:255'],
            'target_ids_text' => ['nullable', 'string'],
            'webhook_url' => ['required_if:driver,webhook', 'nullable', 'url', 'max:500'],
            'severities' => ['required', 'array', 'min:1'],
            'severities.*' => [Rule::in(['critical', 'warning', 'info'])],
            'notify_on_resolved' => ['boolean'],
            'cooldown_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'quiet_hours_start' => ['nullable', 'date_format:H:i'],
            'quiet_hours_end' => ['nullable', 'date_format:H:i'],
            'bypass_quiet_for_critical' => ['boolean'],
            'is_active' => ['boolean'],
        ]);
    }

    private function buildChannelConfig(array $data, array $existing): array
    {
        if ($data['driver'] === 'webhook') {
            return [
                'webhook_url' => $data['webhook_url'] ?? ($existing['webhook_url'] ?? ''),
            ];
        }

        $rawTargets = (string) ($data['target_ids_text'] ?? '');
        $targetIds = array_values(array_filter(array_map(
            'trim',
            preg_split('/[\r\n,]+/', $rawTargets) ?: []
        )));

        return [
            'channel_access_token' => ! empty($data['channel_access_token'])
                ? trim((string) $data['channel_access_token'])
                : ($existing['channel_access_token'] ?? ''),
            'channel_secret' => ! empty($data['channel_secret'])
                ? trim((string) $data['channel_secret'])
                : ($existing['channel_secret'] ?? ''),
            'target_ids' => $targetIds,
        ];
    }
}
