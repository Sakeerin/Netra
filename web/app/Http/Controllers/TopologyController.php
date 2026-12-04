<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveTopologyLayoutRequest;
use App\Models\Device;
use App\Models\DeviceInterface;
use App\Models\InterfaceMetric;
use App\Models\TopologyLayout;
use App\Models\TopologyLink;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class TopologyController extends Controller
{
    public function index(Request $request): Response
    {
        $mapKey = (string) $request->query('map', 'default');
        $focusDeviceId = $request->filled('focus_device') ? (int) $request->query('focus_device') : null;

        return Inertia::render('Topology/Index', [
            'initialTopology' => $this->buildTopologyPayload($mapKey),
            'focusDeviceId' => $focusDeviceId,
            'mapKey' => $mapKey,
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $mapKey = (string) $request->query('map', 'default');

        return response()->json($this->buildTopologyPayload($mapKey));
    }

    public function saveLayout(SaveTopologyLayoutRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $mapKey = $validated['map_key'] ?? 'default';
        $userId = $request->user()?->id;
        $now = now();

        DB::transaction(function () use ($validated, $mapKey, $userId, $now) {
            foreach ($validated['positions'] as $pos) {
                TopologyLayout::updateOrCreate(
                    [
                        'map_key' => $mapKey,
                        'device_id' => (int) $pos['device_id'],
                    ],
                    [
                        'pos_x' => round((float) $pos['pos_x'], 2),
                        'pos_y' => round((float) $pos['pos_y'], 2),
                        'is_locked' => (bool) ($pos['is_locked'] ?? false),
                        'updated_by' => $userId,
                        'updated_at' => $now,
                    ]
                );
            }
        });

        return response()->json([
            'message' => 'บันทึกตำแหน่งแผนผังเครือข่ายสำหรับทุกคนเรียบร้อยแล้ว',
            'saved_count' => count($validated['positions']),
            'layout_saved_by' => $request->user()?->name ?? 'Admin',
            'layout_updated_at' => $now->toIso8601String(),
        ]);
    }

    public function metrics(Request $request): JsonResponse
    {
        $range = (string) $request->query('range', '1h');
        $hours = match ($range) {
            '6h' => 6,
            '24h' => 24,
            default => 1,
        };

        $interface = null;

        if ($request->filled('interface_id')) {
            $interface = DeviceInterface::find((int) $request->query('interface_id'));
        } elseif ($request->filled('link_id')) {
            $link = TopologyLink::find((int) $request->query('link_id'));
            if ($link) {
                $ifId = $link->src_interface_id ?? $link->dst_interface_id;
                if ($ifId) {
                    $interface = DeviceInterface::find($ifId);
                }
            }
        } elseif ($request->filled('device_id')) {
            $interface = DeviceInterface::query()
                ->where('device_id', (int) $request->query('device_id'))
                ->orderByDesc('is_uplink')
                ->orderByDesc('last_util_pct')
                ->first();
        }

        if (! $interface) {
            return response()->json([
                'interface_id' => null,
                'if_name' => null,
                'speed_mbps' => 0,
                'range' => $range,
                'points' => [],
                'summary' => [
                    'peak_in_bps' => 0,
                    'peak_out_bps' => 0,
                    'avg_util_pct' => 0,
                    'max_util_pct' => 0,
                ],
            ]);
        }

        $since = now()->subHours($hours);
        $rows = InterfaceMetric::query()
            ->where('interface_id', $interface->id)
            ->where('time', '>=', $since)
            ->orderBy('time')
            ->limit(288)
            ->get();

        $points = $rows->map(fn (InterfaceMetric $m) => [
            'time' => $m->time?->toIso8601String(),
            'label' => $m->time?->timezone(config('app.timezone', 'Asia/Bangkok'))->format('H:i'),
            'in_bps' => (int) $m->in_bps,
            'out_bps' => (int) $m->out_bps,
            'util_pct' => round((float) $m->util_pct, 2),
            'errors' => (int) $m->in_errors_delta + (int) $m->out_errors_delta,
        ])->values();

        return response()->json([
            'interface_id' => $interface->id,
            'if_name' => $interface->if_name,
            'speed_mbps' => (int) $interface->speed_mbps,
            'range' => $range,
            'points' => $points,
            'summary' => [
                'peak_in_bps' => (int) ($rows->max('in_bps') ?? 0),
                'peak_out_bps' => (int) ($rows->max('out_bps') ?? 0),
                'avg_util_pct' => round((float) ($rows->avg('util_pct') ?? 0), 2),
                'max_util_pct' => round((float) ($rows->max('util_pct') ?? 0), 2),
            ],
        ]);
    }

    public function buildTopologyPayload(string $mapKey = 'default'): array
    {
        $devices = Device::query()
            ->with(['interfaces' => fn ($q) => $q->orderBy('if_index')])
            ->orderBy('id')
            ->get();

        $links = TopologyLink::query()
            ->with([
                'sourceDevice:id,name,ip_address,device_type,is_managed,status',
                'targetDevice:id,name,ip_address,device_type,is_managed,status',
                'sourceInterface',
                'targetInterface',
            ])
            ->orderBy('id')
            ->get();

        $layouts = TopologyLayout::query()
            ->where('map_key', $mapKey)
            ->get()
            ->keyBy('device_id');

        $latestLayout = $layouts->sortByDesc('updated_at')->first();
        $layoutSavedBy = null;
        if ($latestLayout && $latestLayout->updated_by) {
            $layoutSavedBy = User::query()->where('id', $latestLayout->updated_by)->value('name');
        }

        // Track link participation & whether device is only connected via estimated MAC+ARP links
        $linkCountByDevice = [];
        $confirmedCountByDevice = [];
        $estimatedCountByDevice = [];

        foreach ($links as $link) {
            foreach ([$link->src_device_id, $link->dst_device_id] as $devId) {
                $linkCountByDevice[$devId] = ($linkCountByDevice[$devId] ?? 0) + 1;
                if ($link->confidence === 'confirmed') {
                    $confirmedCountByDevice[$devId] = ($confirmedCountByDevice[$devId] ?? 0) + 1;
                } else {
                    $estimatedCountByDevice[$devId] = ($estimatedCountByDevice[$devId] ?? 0) + 1;
                }
            }
        }

        $nodes = [];
        $unplacedDevices = [];
        $estimatedDevicesCount = 0;

        foreach ($devices as $device) {
            $totalDevLinks = $linkCountByDevice[$device->id] ?? 0;
            $confirmedDevLinks = $confirmedCountByDevice[$device->id] ?? 0;
            $estimatedDevLinks = $estimatedCountByDevice[$device->id] ?? 0;
            $isEstimatedOnly = $totalDevLinks > 0 && $confirmedDevLinks === 0 && $estimatedDevLinks > 0;

            if ($isEstimatedOnly) {
                $estimatedDevicesCount++;
            }

            if ($totalDevLinks === 0) {
                $unplacedDevices[] = [
                    'id' => $device->id,
                    'name' => $device->name,
                    'ip_address' => $device->ip_address,
                    'mac_address' => $device->mac_address,
                    'device_type' => $device->device_type,
                    'vendor' => $device->vendor,
                    'model' => $device->model,
                    'status' => $device->status,
                    'latency_ms' => $device->latency_ms,
                ];
                continue;
            }

            /** @var TopologyLayout|null $layout */
            $layout = $layouts->get($device->id);

            $nodes[] = [
                'id' => (string) $device->id,
                'device_id' => $device->id,
                'name' => $device->name,
                'sys_name' => $device->sys_name,
                'sys_descr' => $device->sys_descr,
                'ip_address' => $device->ip_address,
                'mac_address' => $device->mac_address,
                'device_type' => $device->device_type,
                'vendor' => $device->vendor,
                'model' => $device->model,
                'is_managed' => (bool) $device->is_managed,
                'status' => $device->status,
                'latency_ms' => $device->latency_ms,
                'sys_uptime_ticks' => $device->sys_uptime_ticks,
                'last_polled_at' => $device->last_polled_at?->toIso8601String(),
                'is_estimated' => $isEstimatedOnly,
                'pos_x' => $layout?->pos_x,
                'pos_y' => $layout?->pos_y,
                'is_locked' => (bool) ($layout?->is_locked ?? false),
                'interfaces' => $device->interfaces->map(fn ($iface) => [
                    'id' => $iface->id,
                    'if_index' => $iface->if_index,
                    'if_name' => $iface->if_name,
                    'if_alias' => $iface->if_alias,
                    'speed_mbps' => (int) $iface->speed_mbps,
                    'oper_status' => (int) $iface->oper_status,
                    'is_uplink' => (bool) $iface->is_uplink,
                    'in_bps' => (int) $iface->last_in_bps,
                    'out_bps' => (int) $iface->last_out_bps,
                    'util_pct' => round((float) $iface->last_util_pct, 2),
                ])->values()->all(),
            ];
        }

        $infraTypes = ['switch', 'router', 'firewall'];
        $uplinkCount = 0;
        $downLinksCount = 0;
        $problemLinksCount = 0;
        $estimatedLinksCount = 0;

        $edges = [];
        foreach ($links as $link) {
            $srcDev = $link->sourceDevice;
            $dstDev = $link->targetDevice;
            if (! $srcDev || ! $dstDev) {
                continue;
            }

            $srcIface = $link->sourceInterface;
            $dstIface = $link->targetInterface;

            $isUplink = (bool) ($srcIface?->is_uplink || $dstIface?->is_uplink || (
                in_array($srcDev->device_type, $infraTypes, true) &&
                in_array($dstDev->device_type, $infraTypes, true)
            ));

            if ($isUplink) {
                $uplinkCount++;
            }
            if ($link->status === 'down') {
                $downLinksCount++;
            } elseif (in_array($link->status, ['high_util', 'lag_partial', 'stale'], true)) {
                $problemLinksCount++;
            }
            if ($link->confidence === 'estimated') {
                $estimatedLinksCount++;
            }

            $inBps = max((int) ($srcIface?->last_in_bps ?? 0), (int) ($dstIface?->last_out_bps ?? 0));
            $outBps = max((int) ($srcIface?->last_out_bps ?? 0), (int) ($dstIface?->last_in_bps ?? 0));
            $utilPct = max((float) ($srcIface?->last_util_pct ?? 0), (float) ($dstIface?->last_util_pct ?? 0));
            $speedMbps = (int) ($link->speed_mbps ?: ($srcIface?->speed_mbps ?? $dstIface?->speed_mbps ?? 0));

            $edges[] = [
                'id' => 'link-'.$link->id,
                'link_id' => $link->id,
                'canonical_key' => $link->canonical_key,
                'source' => (string) $link->src_device_id,
                'target' => (string) $link->dst_device_id,
                'src_device_id' => $link->src_device_id,
                'dst_device_id' => $link->dst_device_id,
                'src_device_name' => $srcDev->name,
                'dst_device_name' => $dstDev->name,
                'src_device_type' => $srcDev->device_type,
                'dst_device_type' => $dstDev->device_type,
                'src_is_managed' => (bool) $srcDev->is_managed,
                'dst_is_managed' => (bool) $dstDev->is_managed,
                'src_ip' => $srcDev->ip_address,
                'dst_ip' => $dstDev->ip_address,
                'src_port' => $srcIface?->if_name,
                'dst_port' => $dstIface?->if_name,
                'discovery_protocol' => $link->discovery_protocol,
                'confidence' => $link->confidence,
                'is_lag' => (bool) $link->is_lag,
                'lag_member_active' => (int) $link->lag_member_active,
                'lag_member_total' => (int) $link->lag_member_total,
                'speed_mbps' => $speedMbps,
                'status' => $link->status,
                'is_uplink' => $isUplink,
                'in_bps' => $inBps,
                'out_bps' => $outBps,
                'util_pct' => round($utilPct, 1),
                'missed_polls' => (int) $link->missed_polls,
                'last_seen_at' => $link->last_seen_at?->toIso8601String(),
            ];
        }

        return [
            'summary' => [
                'total_devices' => $devices->count(),
                'placed_devices' => count($nodes),
                'total_links' => count($edges),
                'uplink_links' => $uplinkCount,
                'down_links' => $downLinksCount,
                'problem_links' => $problemLinksCount,
                'down_devices' => $devices->whereIn('status', ['down', 'critical'])->count(),
                'unplaced_devices' => count($unplacedDevices),
                'estimated_devices' => $estimatedDevicesCount,
                'estimated_links' => $estimatedLinksCount,
                'external_devices' => $devices->where('is_managed', false)->count(),
                'layout_saved_by' => $layoutSavedBy,
                'layout_updated_at' => $latestLayout?->updated_at?->toIso8601String(),
                'last_updated_at' => now()->format('H:i:s'),
            ],
            'nodes' => $nodes,
            'edges' => $edges,
            'unplaced_devices' => $unplacedDevices,
        ];
    }
}
