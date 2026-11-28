<?php

namespace App\Http\Controllers;

use App\Models\Alert;
use App\Models\Device;
use App\Models\DeviceInterface;
use App\Models\TopologyLink;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(): Response
    {
        $devices = Device::query()->get();

        $summary = [
            'total_devices' => $devices->count(),
            'managed_devices' => $devices->where('is_managed', true)->count(),
            'external_devices' => $devices->where('is_managed', false)->count(),
            'up_devices' => $devices->where('status', 'up')->count(),
            'warning_devices' => $devices->where('status', 'warning')->count(),
            'down_devices' => $devices->whereIn('status', ['down', 'critical'])->count(),
            'total_links' => TopologyLink::query()->count(),
            'confirmed_links' => TopologyLink::query()->where('confidence', 'confirmed')->count(),
            'estimated_links' => TopologyLink::query()->where('confidence', 'estimated')->count(),
            'open_alerts' => Alert::query()->where('status', 'open')->count(),
            'avg_latency_ms' => round((float) $devices->whereNotNull('latency_ms')->avg('latency_ms'), 2),
        ];

        $topInterfaces = DeviceInterface::query()
            ->with('device:id,name,ip_address,device_type')
            ->orderByDesc('last_util_pct')
            ->limit(6)
            ->get()
            ->map(fn (DeviceInterface $iface) => [
                'id' => $iface->id,
                'device_name' => $iface->device?->name,
                'device_ip' => $iface->device?->ip_address,
                'if_name' => $iface->if_name,
                'if_alias' => $iface->if_alias,
                'speed_mbps' => $iface->speed_mbps,
                'in_bps' => $iface->last_in_bps,
                'out_bps' => $iface->last_out_bps,
                'util_pct' => round((float) $iface->last_util_pct, 2),
                'oper_status' => $iface->oper_status,
            ]);

        $recentAlerts = Alert::query()
            ->with('device:id,name,ip_address')
            ->orderByDesc('triggered_at')
            ->limit(5)
            ->get();

        $byType = $devices
            ->groupBy('device_type')
            ->map(fn ($items) => $items->count())
            ->toArray();

        return Inertia::render('Dashboard', [
            'summary' => $summary,
            'topInterfaces' => $topInterfaces,
            'recentAlerts' => $recentAlerts,
            'deviceByType' => $byType,
        ]);
    }
}
