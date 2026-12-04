<?php

namespace App\Services;

use App\Jobs\DispatchAlertNotificationsJob;
use App\Models\Alert;
use App\Models\Device;
use App\Models\DeviceInterface;
use App\Models\InterfaceMetric;
use App\Models\TopologyLink;
use Illuminate\Support\Facades\Cache;

class AlertEvaluator
{
    /**
     * Evaluate incoming telemetry payload against Netra's 5 Default Alert Rules & Auto-Resolve logic.
     */
    public function evaluateTelemetry(array $payload, bool $dispatchImmediately = false): array
    {
        $triggeredIds = [];
        $resolvedAlerts = [];

        $devicesPayload = collect($payload['devices'] ?? []);
        $linksPayload = collect($payload['links'] ?? []);

        $deviceMap = Device::query()
            ->whereIn('id', $devicesPayload->pluck('id')->filter()->all())
            ->get()
            ->keyBy('id');

        // 1. Evaluate Device Down (2 consecutive failed cycles => critical) & Recovery
        foreach ($devicesPayload as $devState) {
            $devId = (int) ($devState['id'] ?? 0);
            $status = (string) ($devState['status'] ?? 'unknown');
            if ($devId <= 0) {
                continue;
            }

            /** @var Device|null $device */
            $device = $deviceMap->get($devId);
            if (! $device) {
                continue;
            }

            $fp = "device_down:{$devId}";

            if (in_array($status, ['down', 'critical', 'warning'], true) && ($devState['latency_ms'] ?? null) === null) {
                $failCount = $status === 'down'
                    ? 2
                    : $this->incrementStreak("netra:streak:dev_down:{$devId}");
                $this->resetStreak("netra:streak:recover:{$fp}");

                if ($failCount >= 2) {
                    $alert = $this->openAlertIfNotExists(
                        fingerprint: $fp,
                        severity: 'critical',
                        ruleType: 'device_down',
                        message: "อุปกรณ์ {$device->name} ({$device->ip_address}) ไม่ตอบสนองต่อ ICMP Ping ติดต่อกันเกิน 2 นาที",
                        deviceId: $devId,
                        linkId: null,
                        metadata: [
                            'ip_address' => $device->ip_address,
                            'missed_polls' => $failCount,
                        ]
                    );
                    if ($alert) {
                        $triggeredIds[] = $alert->id;
                    }
                }
            } elseif ($status === 'up') {
                $this->resetStreak("netra:streak:dev_down:{$devId}");
                if ($resolved = $this->checkAutoResolve($fp)) {
                    $resolvedAlerts[] = $resolved;
                }
            }
        }

        // 2. Evaluate Link Rules (Uplink Down, LAG Degraded, High Utilization >=70% x3) & Recovery
        $linkMap = TopologyLink::query()
            ->with(['sourceDevice', 'targetDevice', 'sourceInterface', 'targetInterface'])
            ->whereIn('id', $linksPayload->pluck('id')->filter()->all())
            ->get()
            ->keyBy('id');

        foreach ($linksPayload as $linkState) {
            $linkId = (int) ($linkState['id'] ?? 0);
            if ($linkId <= 0) {
                continue;
            }

            /** @var TopologyLink|null $link */
            $link = $linkMap->get($linkId);
            if (! $link) {
                continue;
            }

            $status = (string) ($linkState['status'] ?? $link->status);
            $utilPct = (float) ($linkState['util_pct'] ?? 0);
            $lagActive = (int) ($linkState['lag_member_active'] ?? $link->lag_member_active);
            $lagTotal = (int) ($linkState['lag_member_total'] ?? $link->lag_member_total);

            $isUplink = (bool) ($link->sourceInterface?->is_uplink || $link->targetInterface?->is_uplink || (
                in_array($link->sourceDevice?->device_type, ['switch', 'router', 'firewall'], true) &&
                in_array($link->targetDevice?->device_type, ['switch', 'router', 'firewall'], true)
            ));

            $srcName = $link->sourceDevice?->name ?? 'Device';
            $dstName = $link->targetDevice?->name ?? 'Neighbor';
            $srcPort = $link->sourceInterface?->if_name ?? '';
            $dstPort = $link->targetInterface?->if_name ?? '';
            $portLabel = trim("{$srcPort} ↔ {$dstPort}", ' ↔');

            // 2A. Uplink / Critical Link Down
            $fpLinkDown = "link_down:{$linkId}";
            if ($isUplink && $status === 'down') {
                $this->resetStreak("netra:streak:recover:{$fpLinkDown}");
                $alert = $this->openAlertIfNotExists(
                    fingerprint: $fpLinkDown,
                    severity: 'critical',
                    ruleType: 'link_down',
                    message: "สายหลัก Uplink หลุด: {$srcName} ↔ {$dstName}".($portLabel ? " ({$portLabel})" : ''),
                    deviceId: $link->src_device_id,
                    linkId: $linkId,
                    metadata: [
                        'ip_address' => $link->sourceDevice?->ip_address,
                        'port_label' => $portLabel,
                        'speed_mbps' => $link->speed_mbps,
                    ]
                );
                if ($alert) {
                    $triggeredIds[] = $alert->id;
                }
            } elseif ($status !== 'down') {
                if ($resolved = $this->checkAutoResolve($fpLinkDown)) {
                    $resolvedAlerts[] = $resolved;
                }
            }

            // 2B. LAG Degraded (Warning)
            $fpLag = "lag_degraded:{$linkId}";
            if ($link->is_lag && $lagTotal > 1 && $lagActive > 0 && $lagActive < $lagTotal) {
                $this->resetStreak("netra:streak:recover:{$fpLag}");
                $alert = $this->openAlertIfNotExists(
                    fingerprint: $fpLag,
                    severity: 'warning',
                    ruleType: 'lag_degraded',
                    message: "กลุ่มสาย LAG ผิดปกติ ({$lagActive}/{$lagTotal} เส้นทำงาน): {$srcName} ↔ {$dstName}",
                    deviceId: $link->src_device_id,
                    linkId: $linkId,
                    metadata: [
                        'lag_member_active' => $lagActive,
                        'lag_member_total' => $lagTotal,
                    ]
                );
                if ($alert) {
                    $triggeredIds[] = $alert->id;
                }
            } elseif (! $link->is_lag || ($lagActive >= $lagTotal && $status !== 'down')) {
                if ($resolved = $this->checkAutoResolve($fpLag)) {
                    $resolvedAlerts[] = $resolved;
                }
            }

            // 2C. High Utilization >= 70% for 3 consecutive cycles (Warning)
            $fpUtil = "high_util:{$linkId}";
            if ($utilPct >= 70.0) {
                $utilStreak = $this->incrementStreak("netra:streak:high_util:{$linkId}");
                $this->resetStreak("netra:streak:recover:{$fpUtil}");

                if ($utilStreak >= 3) {
                    $alert = $this->openAlertIfNotExists(
                        fingerprint: $fpUtil,
                        severity: 'warning',
                        ruleType: 'high_util',
                        message: sprintf('ทราฟฟิกสูงต่อเนื่อง %.1f%% บนลิงก์ %s ↔ %s', $utilPct, $srcName, $dstName),
                        deviceId: $link->src_device_id,
                        linkId: $linkId,
                        metadata: [
                            'util_pct' => round($utilPct, 1),
                            'consecutive_polls' => $utilStreak,
                        ]
                    );
                    if ($alert) {
                        $triggeredIds[] = $alert->id;
                    }
                }
            } else {
                $this->resetStreak("netra:streak:high_util:{$linkId}");
                if ($resolved = $this->checkAutoResolve($fpUtil)) {
                    $resolvedAlerts[] = $resolved;
                }
            }
        }

        // 3. Evaluate Port Errors Spike (> 10 errors in latest 1-minute sample)
        $recentErrorMetrics = InterfaceMetric::query()
            ->where('time', '>=', now()->subMinutes(2))
            ->whereRaw('(in_errors_delta + out_errors_delta) > 10')
            ->get();

        foreach ($recentErrorMetrics as $errMetric) {
            $iface = DeviceInterface::with('device')->find($errMetric->interface_id);
            if (! $iface || ! $iface->device) {
                continue;
            }
            $totalErr = (int) $errMetric->in_errors_delta + (int) $errMetric->out_errors_delta;
            $fpErr = "port_errors:{$iface->id}";
            $alert = $this->openAlertIfNotExists(
                fingerprint: $fpErr,
                severity: 'warning',
                ruleType: 'port_errors',
                message: "พบ Packet Errors สูงผิดปกติ ({$totalErr} errors/นาที) บนพอร์ต {$iface->if_name} ของ {$iface->device->name}",
                deviceId: $iface->device_id,
                linkId: null,
                metadata: [
                    'interface_id' => $iface->id,
                    'if_name' => $iface->if_name,
                    'errors_delta' => $totalErr,
                ]
            );
            if ($alert) {
                $triggeredIds[] = $alert->id;
            }
        }

        // Enqueue Triggered Alerts into Aggregation Window (or dispatch immediately in tests)
        if (! empty($triggeredIds)) {
            $this->scheduleAggregatedDispatch($triggeredIds, $dispatchImmediately);
        }

        // Dispatch Resolved Notifications
        foreach ($resolvedAlerts as $resItem) {
            DispatchAlertNotificationsJob::dispatch(
                'resolved',
                [$resItem['alert']->id],
                $resItem['downtime']
            );
        }

        return [
            'triggered_ids' => $triggeredIds,
            'resolved_ids' => array_map(fn ($r) => $r['alert']->id, $resolvedAlerts),
        ];
    }

    private function scheduleAggregatedDispatch(array $newAlertIds, bool $immediate): void
    {
        $existing = Cache::get(DispatchAlertNotificationsJob::AGGREGATION_BUCKET_KEY, []);
        $merged = array_values(array_unique(array_merge(is_array($existing) ? $existing : [], $newAlertIds)));
        Cache::put(DispatchAlertNotificationsJob::AGGREGATION_BUCKET_KEY, $merged, 300);

        $windowSec = $immediate ? 0 : (int) config('netra.line.aggregate_window_sec', 20);

        if ($windowSec <= 0) {
            DispatchAlertNotificationsJob::dispatchSync('triggered');
            return;
        }

        if (! Cache::has(DispatchAlertNotificationsJob::AGGREGATION_LOCK_KEY)) {
            Cache::put(DispatchAlertNotificationsJob::AGGREGATION_LOCK_KEY, true, $windowSec + 15);
            DispatchAlertNotificationsJob::dispatch('triggered')->delay(now()->addSeconds($windowSec));
        }
    }

    private function openAlertIfNotExists(
        string $fingerprint,
        string $severity,
        string $ruleType,
        string $message,
        ?int $deviceId,
        ?int $linkId,
        array $metadata
    ): ?Alert {
        $existingOpen = Alert::query()
            ->where('fingerprint', $fingerprint)
            ->whereIn('status', ['open', 'acknowledged'])
            ->first();

        if ($existingOpen) {
            return null;
        }

        return Alert::create([
            'fingerprint' => $fingerprint,
            'device_id' => $deviceId,
            'link_id' => $linkId,
            'severity' => $severity,
            'rule_type' => $ruleType,
            'message' => $message,
            'metadata' => $metadata,
            'status' => 'open',
            'triggered_at' => now(),
        ]);
    }

    /**
     * Spec Section 9.1: Require 2 consecutive healthy polls before resolving an open alert.
     *
     * @return array{alert: Alert, downtime: string}|null
     */
    private function checkAutoResolve(string $fingerprint): ?array
    {
        $openAlert = Alert::query()
            ->where('fingerprint', $fingerprint)
            ->whereIn('status', ['open', 'acknowledged'])
            ->first();

        if (! $openAlert) {
            return null;
        }

        $recoverStreak = $this->incrementStreak("netra:streak:recover:{$fingerprint}");
        if ($recoverStreak < 2) {
            return null;
        }

        $this->resetStreak("netra:streak:recover:{$fingerprint}");

        $resolvedAt = now();
        $downtime = $this->formatDowntime($openAlert->triggered_at, $resolvedAt);

        $openAlert->update([
            'status' => 'resolved',
            'resolved_at' => $resolvedAt,
        ]);

        return [
            'alert' => $openAlert,
            'downtime' => $downtime,
        ];
    }

    public function formatDowntime($triggeredAt, $resolvedAt): string
    {
        if (! $triggeredAt) {
            return 'ไม่ทราบระยะเวลา';
        }
        $totalSec = max(1, (int) $triggeredAt->diffInSeconds($resolvedAt));
        $hours = intdiv($totalSec, 3600);
        $mins = intdiv($totalSec % 3600, 60);
        $secs = $totalSec % 60;

        if ($hours > 0) {
            return "{$hours} ชม. {$mins} นาที";
        }
        if ($mins > 0) {
            return "{$mins} นาที {$secs} วินาที";
        }
        return "{$secs} วินาที";
    }

    private function incrementStreak(string $key): int
    {
        $val = (int) Cache::get($key, 0) + 1;
        Cache::put($key, $val, 900);
        return $val;
    }

    private function resetStreak(string $key): void
    {
        Cache::forget($key);
    }
}
