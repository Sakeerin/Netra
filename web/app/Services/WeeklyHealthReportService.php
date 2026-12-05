<?php

namespace App\Services;

use App\Jobs\SendLineAlertJob;
use App\Models\Alert;
use App\Models\AlertDeliveryLog;
use App\Models\Device;
use App\Models\NotificationChannel;
use App\Models\ServiceProbe;
use App\Models\TopologyLink;
use App\Services\Notifications\LineFlexBuilder;
use Illuminate\Support\Str;
use Throwable;

class WeeklyHealthReportService
{
    public function __construct(
        private readonly CapacityForecastService $capacityService,
        private readonly LineFlexBuilder $flexBuilder
    ) {}

    public function generate(int $days = 7): array
    {
        $tz = (string) config('app.timezone', 'Asia/Bangkok');
        $since = now()->subDays($days);

        $devices = Device::query()->get();
        $managed = $devices->where('is_managed', true);
        $managedCount = max(1, $managed->count());
        $managedUp = $managed->where('status', 'up')->count();

        $links = TopologyLink::query()->get();

        // Alerts over the past 7 days
        $alerts = Alert::query()
            ->with('device:id,name,ip_address,device_type')
            ->where('triggered_at', '>=', $since)
            ->orderByDesc('triggered_at')
            ->get();

        $resolvedAlerts = $alerts->where('status', 'resolved')->filter(fn (Alert $a) => $a->resolved_at && $a->triggered_at);
        $mttrMinutes = 0.0;
        if ($resolvedAlerts->isNotEmpty()) {
            $avgSeconds = $resolvedAlerts->avg(fn (Alert $a) => max(0, $a->triggered_at->diffInSeconds($a->resolved_at)));
            $mttrMinutes = round(((float) $avgSeconds) / 60.0, 1);
        }

        // Availability Score: combines managed device uptime ratio & downtime penalty
        $deviceUpRatio = ($managedUp / $managedCount) * 100.0;
        $openCriticalPenalty = Alert::where('status', 'open')->where('severity', 'critical')->count() * 0.6;
        $availabilityPct = round(max(0.0, min(100.0, $deviceUpRatio - $openCriticalPenalty)), 2);

        $grade = match (true) {
            $availabilityPct >= 99.0 => 'A',
            $availabilityPct >= 96.0 => 'B',
            $availabilityPct >= 90.0 => 'C',
            default => 'D',
        };

        $topOffenders = $alerts
            ->whereNotNull('device_id')
            ->groupBy('device_id')
            ->map(function ($group) {
                /** @var Alert $first */
                $first = $group->first();
                return [
                    'device_id' => $first->device_id,
                    'device_name' => $first->device?->name ?? 'Device #'.$first->device_id,
                    'ip_address' => $first->device?->ip_address,
                    'incident_count' => $group->count(),
                    'critical_count' => $group->where('severity', 'critical')->count(),
                ];
            })
            ->sortByDesc('incident_count')
            ->take(5)
            ->values()
            ->all();

        // Capacity & Headroom Highlights
        $capacity = $this->capacityService->analyze(30);
        $topCapacityPorts = array_slice($capacity['items'], 0, 5);
        $atRiskCount = $capacity['summary']['critical_ports'] + $capacity['summary']['warning_ports'];

        // Application, Hardware & SSL Probes Highlights
        $probes = ServiceProbe::query()->where('is_active', true)->orderBy('status')->get();
        $expiringSsl = $probes
            ->where('probe_type', 'ssl_cert')
            ->filter(fn (ServiceProbe $p) => $p->ssl_days_remaining !== null && $p->ssl_days_remaining <= $p->warn_days_before_expiry)
            ->values();

        $unhealthyProbes = $probes->whereIn('status', ['critical', 'warning'])->values();

        return [
            'period' => [
                'days' => $days,
                'start_date' => $since->copy()->timezone($tz)->format('d/m/Y'),
                'end_date' => now()->timezone($tz)->format('d/m/Y'),
                'generated_at' => now()->timezone($tz)->format('d/m/Y H:i:s (+07)'),
            ],
            'score' => [
                'availability_pct' => $availabilityPct,
                'health_grade' => $grade,
            ],
            'inventory' => [
                'total_devices' => $devices->count(),
                'managed_devices' => $managed->count(),
                'up_devices' => $devices->where('status', 'up')->count(),
                'warning_devices' => $devices->where('status', 'warning')->count(),
                'down_devices' => $devices->whereIn('status', ['down', 'critical'])->count(),
                'avg_latency_ms' => round((float) $devices->whereNotNull('latency_ms')->avg('latency_ms'), 2),
                'total_links' => $links->count(),
                'down_links' => $links->where('status', 'down')->count(),
            ],
            'incidents' => [
                'total_alerts_7d' => $alerts->count(),
                'critical_alerts_7d' => $alerts->where('severity', 'critical')->count(),
                'warning_alerts_7d' => $alerts->where('severity', 'warning')->count(),
                'resolved_alerts_7d' => $alerts->where('status', 'resolved')->count(),
                'open_alerts_now' => Alert::where('status', 'open')->count(),
                'mttr_minutes' => $mttrMinutes,
                'top_offenders' => $topOffenders,
            ],
            'capacity' => [
                'avg_headroom_pct' => $capacity['summary']['avg_headroom_pct'],
                'at_risk_count' => $atRiskCount,
                'top_ports' => $topCapacityPorts,
            ],
            'probes' => [
                'total_probes' => $probes->count(),
                'healthy_probes' => $probes->where('status', 'up')->count(),
                'unhealthy_probes' => $unhealthyProbes->count(),
                'expiring_ssl_count' => $expiringSsl->count(),
                'issues' => $unhealthyProbes->take(6)->map(fn (ServiceProbe $p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'probe_type' => $p->probe_type,
                    'target' => $p->target,
                    'status' => $p->status,
                    'ssl_days_remaining' => $p->ssl_days_remaining,
                    'last_message' => $p->last_message,
                ])->all(),
            ],
        ];
    }

    /**
     * Dispatch Weekly Health Report Flex summary to active LINE Messaging channels.
     *
     * @return array{sent_targets: int, failed_targets: int, message: string}
     */
    public function sendSummaryToLineChannels(?int $channelId = null): array
    {
        $report = $this->generate(7);
        $flex = $this->flexBuilder->buildWeeklyHealthReportFlex($report);

        $query = NotificationChannel::query()->where('driver', 'line_messaging');
        if ($channelId !== null) {
            $query->where('id', $channelId);
        } else {
            $query->where('is_active', true);
        }

        $channels = $query->get();
        if ($channels->isEmpty()) {
            return [
                'sent_targets' => 0,
                'failed_targets' => 0,
                'message' => 'ไม่พบช่องทาง LINE Messaging API ที่เปิดใช้งานอยู่ (กรุณาเปิดใช้งานในหน้า Settings)',
            ];
        }

        $sent = 0;
        $failed = 0;

        foreach ($channels as $ch) {
            $cfg = $ch->getDecryptedConfig();
            $targets = $cfg['target_ids'] ?? [];
            foreach ($targets as $targetId) {
                $targetId = trim((string) $targetId);
                if ($targetId === '') {
                    continue;
                }
                $retryKey = (string) Str::uuid();
                try {
                    SendLineAlertJob::dispatchSync($ch->id, $targetId, $flex, 'weekly_report', null, $retryKey);
                } catch (Throwable) {
                    // Logged inside AlertDeliveryLog
                }

                $log = AlertDeliveryLog::query()
                    ->where('channel_id', $ch->id)
                    ->where('retry_key', $retryKey)
                    ->first();

                if ($log && $log->status === 'sent') {
                    $sent++;
                } else {
                    $failed++;
                }
            }
        }

        return [
            'sent_targets' => $sent,
            'failed_targets' => $failed,
            'message' => $sent > 0
                ? "ส่งรายงานสุขภาพประจำสัปดาห์เข้ากลุ่ม LINE สำเร็จ ({$sent} เป้าหมาย)"
                : "ส่งรายงานไม่สำเร็จ ({$failed} เป้าหมาย — โปรดตรวจสอบ LINE Channel Access Token)",
        ];
    }
}
