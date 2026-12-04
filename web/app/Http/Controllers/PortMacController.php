<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Models\MacArpEntry;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PortMacController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $switchId = $request->filled('switch_id') && $request->query('switch_id') !== 'all'
            ? (int) $request->query('switch_id')
            : null;
        $vlan = $request->filled('vlan') && $request->query('vlan') !== 'all'
            ? (int) $request->query('vlan')
            : null;
        $portRole = (string) $request->query('port_role', 'all'); // all, access, uplink

        $entriesQuery = MacArpEntry::query()
            ->with([
                'switchDevice:id,name,ip_address,vendor,model',
                'interface:id,device_id,if_name,if_alias,speed_mbps,oper_status,is_uplink,last_util_pct',
            ])
            ->orderByDesc('last_seen_at');

        if ($switchId !== null) {
            $entriesQuery->where('switch_id', $switchId);
        }

        if ($vlan !== null) {
            $entriesQuery->where('vlan_id', $vlan);
        }

        if ($portRole === 'access') {
            $entriesQuery->whereHas('interface', fn ($q) => $q->where('is_uplink', false));
        } elseif ($portRole === 'uplink') {
            $entriesQuery->whereHas('interface', fn ($q) => $q->where('is_uplink', true));
        }

        $allEntries = $entriesQuery->limit(500)->get();

        // Cross-match known devices by MAC or IP for instant endpoint identification
        $knownDevices = Device::query()
            ->select(['id', 'name', 'ip_address', 'mac_address', 'device_type', 'status'])
            ->get();

        $deviceByMac = [];
        $deviceByIp = [];
        foreach ($knownDevices as $dev) {
            if ($dev->mac_address) {
                $deviceByMac[strtolower($dev->mac_address)] = $dev;
            }
            if ($dev->ip_address) {
                $deviceByIp[$dev->ip_address] = $dev;
            }
        }

        // Normalize MAC query so 00-50-56, 0050.5610.0115, or 00:50:56 all match seamlessly
        $normalizedMacNeedle = strtolower(preg_replace('/[^0-9a-fA-F]/', '', $search) ?? '');

        $rows = $allEntries->map(function (MacArpEntry $entry) use ($deviceByMac, $deviceByIp) {
            $macLower = strtolower((string) $entry->mac_address);
            $matchedDevice = $deviceByMac[$macLower]
                ?? ($entry->ip_address ? ($deviceByIp[$entry->ip_address] ?? null) : null);

            return [
                'id' => $entry->id,
                'switch_id' => $entry->switch_id,
                'switch_name' => $entry->switchDevice?->name ?? 'Unknown Switch',
                'switch_ip' => $entry->switchDevice?->ip_address,
                'interface_id' => $entry->interface_id,
                'if_name' => $entry->interface?->if_name ?? '—',
                'if_alias' => $entry->interface?->if_alias,
                'speed_mbps' => (int) ($entry->interface?->speed_mbps ?? 0),
                'is_uplink' => (bool) ($entry->interface?->is_uplink ?? false),
                'vlan_id' => $entry->vlan_id,
                'mac_address' => $macLower,
                'ip_address' => $entry->ip_address,
                'vendor_oui' => $entry->vendor_oui,
                'matched_device' => $matchedDevice ? [
                    'id' => $matchedDevice->id,
                    'name' => $matchedDevice->name,
                    'device_type' => $matchedDevice->device_type,
                    'status' => $matchedDevice->status,
                ] : null,
                'last_seen_at' => $entry->last_seen_at?->toIso8601String(),
            ];
        })->filter(function (array $row) use ($search, $normalizedMacNeedle) {
            if ($search === '') {
                return true;
            }
            $q = strtolower($search);
            $hay = strtolower(implode(' ', [
                $row['mac_address'],
                $row['ip_address'] ?? '',
                $row['vendor_oui'] ?? '',
                $row['switch_name'],
                $row['switch_ip'] ?? '',
                $row['if_name'],
                $row['if_alias'] ?? '',
                $row['matched_device']['name'] ?? '',
                $row['vlan_id'] ? 'vlan '.$row['vlan_id'] : '',
            ]));

            if (str_contains($hay, $q)) {
                return true;
            }

            if (strlen($normalizedMacNeedle) >= 4) {
                $rawHex = str_replace(':', '', $row['mac_address']);
                if (str_contains($rawHex, $normalizedMacNeedle)) {
                    return true;
                }
            }

            return false;
        })->values();

        $switches = Device::query()
            ->whereIn('device_type', ['switch', 'router', 'firewall'])
            ->orderBy('name')
            ->get(['id', 'name', 'ip_address']);

        $vlans = MacArpEntry::query()
            ->whereNotNull('vlan_id')
            ->distinct()
            ->orderBy('vlan_id')
            ->pluck('vlan_id')
            ->values();

        return Inertia::render('Network/PortMac', [
            'entries' => $rows,
            'switches' => $switches,
            'vlans' => $vlans,
            'filters' => [
                'search' => $search,
                'switch_id' => $switchId ? (string) $switchId : 'all',
                'vlan' => $vlan ? (string) $vlan : 'all',
                'port_role' => $portRole,
            ],
            'stats' => [
                'total_entries' => MacArpEntry::count(),
                'resolved_arp' => MacArpEntry::whereNotNull('ip_address')->count(),
                'matched_devices' => $rows->whereNotNull('matched_device')->count(),
                'vlan_count' => $vlans->count(),
            ],
        ]);
    }
}
