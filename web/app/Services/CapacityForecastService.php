<?php

namespace App\Services;

use App\Models\DeviceInterface;
use App\Models\InterfaceMetric;
use Illuminate\Support\Collection;

class CapacityForecastService
{
    public const CAPACITY_THRESHOLD_PCT = 80.0;

    /**
     * Compute P95 utilization, remaining headroom, weekly growth slope, and days-to-80% forecast.
     */
    public function analyze(int $windowDays = 30): array
    {
        $windowDays = in_array($windowDays, [7, 30, 90], true) ? $windowDays : 30;
        $since = now()->subDays($windowDays);

        $interfaces = DeviceInterface::query()
            ->with('device:id,name,ip_address,device_type,status')
            ->where('speed_mbps', '>', 0)
            ->orderByDesc('last_util_pct')
            ->get();

        if ($interfaces->isEmpty()) {
            return [
                'window_days' => $windowDays,
                'summary' => [
                    'analyzed_ports' => 0,
                    'critical_ports' => 0,
                    'warning_ports' => 0,
                    'avg_headroom_pct' => 100.0,
                ],
                'items' => [],
            ];
        }

        $metricsByIf = InterfaceMetric::query()
            ->whereIn('interface_id', $interfaces->pluck('id')->all())
            ->where('time', '>=', $since)
            ->orderBy('time')
            ->get(['interface_id', 'time', 'util_pct', 'in_bps', 'out_bps'])
            ->groupBy('interface_id');

        $items = [];
        $criticalCount = 0;
        $warningCount = 0;
        $headroomSum = 0.0;

        foreach ($interfaces as $iface) {
            if (! $iface->device) {
                continue;
            }

            /** @var Collection<int, InterfaceMetric> $samples */
            $samples = $metricsByIf->get($iface->id, collect());
            $forecast = $this->computeInterfaceForecast($iface, $samples);

            if ($forecast['risk_level'] === 'critical') {
                $criticalCount++;
            } elseif ($forecast['risk_level'] === 'warning') {
                $warningCount++;
            }

            $headroomSum += $forecast['headroom_pct'];
            $items[] = $forecast;
        }

        // Sort: critical first, then warning, then lowest days_to_threshold / highest p95_util_pct
        usort($items, function (array $a, array $b) {
            $rank = ['critical' => 0, 'warning' => 1, 'healthy' => 2];
            if ($rank[$a['risk_level']] !== $rank[$b['risk_level']]) {
                return $rank[$a['risk_level']] <=> $rank[$b['risk_level']];
            }
            return $b['p95_util_pct'] <=> $a['p95_util_pct'];
        });

        $analyzedCount = count($items);

        return [
            'window_days' => $windowDays,
            'summary' => [
                'analyzed_ports' => $analyzedCount,
                'critical_ports' => $criticalCount,
                'warning_ports' => $warningCount,
                'avg_headroom_pct' => $analyzedCount > 0 ? round($headroomSum / $analyzedCount, 1) : 100.0,
            ],
            'items' => $items,
        ];
    }

    /**
     * @param  Collection<int, InterfaceMetric>  $samples
     */
    private function computeInterfaceForecast(DeviceInterface $iface, Collection $samples): array
    {
        $currentUtil = round((float) $iface->last_util_pct, 1);

        if ($samples->count() < 2) {
            $p95Util = $currentUtil;
            $peakUtil = $currentUtil;
            $avgUtil = $currentUtil;
            $slopePerDay = 0.0;
        } else {
            $utils = $samples->pluck('util_pct')->map(fn ($v) => (float) $v)->sort()->values()->all();
            $count = count($utils);
            $p95Idx = min($count - 1, (int) floor($count * 0.95));

            $p95Util = round($utils[$p95Idx], 1);
            $peakUtil = round(max($currentUtil, $utils[$count - 1]), 1);
            $avgUtil = round(array_sum($utils) / $count, 1);

            $slopePerDay = $this->linearRegressionSlopePerDay($samples);
        }

        $p95Util = max($p95Util, $currentUtil);
        $headroomPct = max(0.0, round(100.0 - $p95Util, 1));
        $headroomMbps = max(0, (int) round($iface->speed_mbps * ($headroomPct / 100.0)));
        $growthPerWeek = round($slopePerDay * 7.0, 2);

        $daysToThreshold = null;
        if ($p95Util >= self::CAPACITY_THRESHOLD_PCT) {
            $daysToThreshold = 0;
        } elseif ($slopePerDay > 0.02) {
            $projected = (int) ceil((self::CAPACITY_THRESHOLD_PCT - $p95Util) / $slopePerDay);
            if ($projected <= 365) {
                $daysToThreshold = $projected;
            }
        }

        $riskLevel = 'healthy';
        if ($p95Util >= self::CAPACITY_THRESHOLD_PCT || ($daysToThreshold !== null && $daysToThreshold <= 14)) {
            $riskLevel = 'critical';
        } elseif ($p95Util >= 65.0 || ($daysToThreshold !== null && $daysToThreshold <= 45)) {
            $riskLevel = 'warning';
        }

        return [
            'interface_id' => $iface->id,
            'device_id' => $iface->device_id,
            'device_name' => $iface->device?->name ?? 'Unknown',
            'device_ip' => $iface->device?->ip_address,
            'device_type' => $iface->device?->device_type ?? 'unknown',
            'if_name' => $iface->if_name,
            'if_alias' => $iface->if_alias,
            'is_uplink' => (bool) $iface->is_uplink,
            'speed_mbps' => (int) $iface->speed_mbps,
            'current_util_pct' => $currentUtil,
            'avg_util_pct' => $avgUtil,
            'p95_util_pct' => $p95Util,
            'peak_util_pct' => $peakUtil,
            'headroom_pct' => $headroomPct,
            'headroom_mbps' => $headroomMbps,
            'growth_pct_per_week' => $growthPerWeek,
            'days_to_threshold' => $daysToThreshold,
            'risk_level' => $riskLevel,
            'sample_count' => $samples->count(),
        ];
    }

    /**
     * Ordinary Least Squares (OLS) slope of util_pct per elapsed day.
     *
     * @param  Collection<int, InterfaceMetric>  $samples
     */
    private function linearRegressionSlopePerDay(Collection $samples): float
    {
        $firstTs = $samples->first()?->time?->getTimestamp() ?? 0;
        $lastTs = $samples->last()?->time?->getTimestamp() ?? 0;

        // Require at least 30 minutes of time span to compute a meaningful slope
        if ($lastTs - $firstTs < 1800) {
            return 0.0;
        }

        $n = $samples->count();
        $sumX = 0.0;
        $sumY = 0.0;
        $sumXY = 0.0;
        $sumXX = 0.0;

        foreach ($samples as $s) {
            $ts = $s->time?->getTimestamp() ?? $firstTs;
            $xDays = ($ts - $firstTs) / 86400.0;
            $yUtil = (float) $s->util_pct;

            $sumX += $xDays;
            $sumY += $yUtil;
            $sumXY += $xDays * $yUtil;
            $sumXX += $xDays * $xDays;
        }

        $denominator = ($n * $sumXX) - ($sumX * $sumX);
        if (abs($denominator) < 1e-9) {
            return 0.0;
        }

        return (($n * $sumXY) - ($sumX * $sumY)) / $denominator;
    }
}
