<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDeviceRequest;
use App\Http\Requests\TestSnmpConnectionRequest;
use App\Http\Requests\UpdateDeviceRequest;
use App\Http\Resources\DeviceResource;
use App\Models\Device;
use App\Services\SnmpProbeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class DeviceController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        $type = (string) $request->query('type', '');

        $query = Device::query()->withCount('interfaces')->orderBy('name');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sys_name', 'like', "%{$search}%")
                    ->orWhere('vendor', 'like', "%{$search}%")
                    ->orWhere('model', 'like', "%{$search}%")
                    ->orWhereRaw('CAST(ip_address AS TEXT) LIKE ?', ["%{$search}%"]);
            });
        }

        if ($status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }

        if ($type !== '' && $type !== 'all') {
            $query->where('device_type', $type);
        }

        $devices = $query->get();
        $allStats = Device::query()->selectRaw("
            COUNT(*) as total,
            SUM(CASE WHEN status = 'up' THEN 1 ELSE 0 END) as up_count,
            SUM(CASE WHEN status = 'warning' THEN 1 ELSE 0 END) as warning_count,
            SUM(CASE WHEN status IN ('down', 'critical') THEN 1 ELSE 0 END) as down_count,
            SUM(CASE WHEN is_managed = false THEN 1 ELSE 0 END) as external_count
        ")->first();

        return Inertia::render('Devices/Index', [
            'devices' => DeviceResource::collection($devices)->resolve(),
            'filters' => [
                'search' => $search,
                'status' => $status ?: 'all',
                'type' => $type ?: 'all',
            ],
            'stats' => [
                'total' => (int) ($allStats->total ?? 0),
                'up' => (int) ($allStats->up_count ?? 0),
                'warning' => (int) ($allStats->warning_count ?? 0),
                'down' => (int) ($allStats->down_count ?? 0),
                'external' => (int) ($allStats->external_count ?? 0),
            ],
            'deviceTypes' => Device::TYPES,
        ]);
    }

    public function store(StoreDeviceRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $device = new Device([
            'name' => $data['name'],
            'ip_address' => $data['ip_address'],
            'mac_address' => ! empty($data['mac_address']) ? strtolower($data['mac_address']) : null,
            'device_type' => $data['device_type'],
            'vendor' => $data['vendor'] ?? null,
            'model' => $data['model'] ?? null,
            'is_managed' => $data['is_managed'] ?? true,
            'snmp_version' => $data['snmp_version'],
            'snmp_port' => $data['snmp_port'],
            'status' => 'unknown',
        ]);

        $this->applySnmpCredentials($device, $data, isUpdate: false);
        $device->save();

        $this->notifyPollerConfigReload();

        return redirect()->route('devices.index')
            ->with('success', "เพิ่มอุปกรณ์ {$device->name} ({$device->ip_address}) เรียบร้อยแล้ว");
    }

    public function update(UpdateDeviceRequest $request, Device $device): RedirectResponse
    {
        $data = $request->validated();

        $device->fill([
            'name' => $data['name'],
            'ip_address' => $data['ip_address'] ?? null,
            'mac_address' => ! empty($data['mac_address']) ? strtolower($data['mac_address']) : null,
            'device_type' => $data['device_type'],
            'vendor' => $data['vendor'] ?? null,
            'model' => $data['model'] ?? null,
            'is_managed' => $data['is_managed'] ?? true,
            'snmp_version' => $data['snmp_version'],
            'snmp_port' => $data['snmp_port'],
        ]);

        $this->applySnmpCredentials($device, $data, isUpdate: true);
        $device->save();

        $this->notifyPollerConfigReload();

        return redirect()->route('devices.index')
            ->with('success', "อัปเดตข้อมูลอุปกรณ์ {$device->name} เรียบร้อยแล้ว");
    }

    public function destroy(Device $device): RedirectResponse
    {
        $name = $device->name;
        $device->delete();

        $this->notifyPollerConfigReload();

        return redirect()->route('devices.index')
            ->with('success', "ลบอุปกรณ์ {$name} ออกจากระบบแล้ว");
    }

    public function testConnection(TestSnmpConnectionRequest $request, SnmpProbeService $probeService): JsonResponse
    {
        $data = $request->validated();

        $existingCreds = [];
        if (! empty($data['device_id'])) {
            $existingDevice = Device::find($data['device_id']);
            if ($existingDevice) {
                $existingCreds = $existingDevice->getDecryptedSnmpCredentials();
            }
        }

        $credentials = [
            'community' => ! empty($data['snmp_community']) ? $data['snmp_community'] : ($existingCreds['community'] ?? null),
            'username' => ! empty($data['snmp_username']) ? $data['snmp_username'] : ($existingCreds['username'] ?? null),
            'security_level' => $data['snmp_security_level'] ?? ($existingCreds['security_level'] ?? 'authPriv'),
            'auth_protocol' => $data['snmp_auth_protocol'] ?? ($existingCreds['auth_protocol'] ?? 'SHA'),
            'auth_passphrase' => ! empty($data['snmp_auth_passphrase']) ? $data['snmp_auth_passphrase'] : ($existingCreds['auth_passphrase'] ?? null),
            'priv_protocol' => $data['snmp_priv_protocol'] ?? ($existingCreds['priv_protocol'] ?? 'AES'),
            'priv_passphrase' => ! empty($data['snmp_priv_passphrase']) ? $data['snmp_priv_passphrase'] : ($existingCreds['priv_passphrase'] ?? null),
        ];

        $result = $probeService->probe(
            $data['ip_address'],
            $data['snmp_version'],
            (int) $data['snmp_port'],
            $credentials
        );

        return response()->json($result);
    }

    private function applySnmpCredentials(Device $device, array $data, bool $isUpdate): void
    {
        if ($data['snmp_version'] === 'none') {
            $device->setSnmpCredentials(null);
            return;
        }

        $existing = $isUpdate ? $device->getDecryptedSnmpCredentials() : [];

        if ($data['snmp_version'] === 'v2c') {
            $community = ! empty($data['snmp_community'])
                ? $data['snmp_community']
                : ($existing['community'] ?? null);

            if ($community !== null) {
                $device->setSnmpCredentials(['community' => $community]);
            }
            return;
        }

        if ($data['snmp_version'] === 'v3') {
            $device->setSnmpCredentials([
                'username' => ! empty($data['snmp_username']) ? $data['snmp_username'] : ($existing['username'] ?? null),
                'security_level' => $data['snmp_security_level'] ?? ($existing['security_level'] ?? 'authPriv'),
                'auth_protocol' => $data['snmp_auth_protocol'] ?? ($existing['auth_protocol'] ?? 'SHA'),
                'auth_passphrase' => ! empty($data['snmp_auth_passphrase']) ? $data['snmp_auth_passphrase'] : ($existing['auth_passphrase'] ?? null),
                'priv_protocol' => $data['snmp_priv_protocol'] ?? ($existing['priv_protocol'] ?? 'AES'),
                'priv_passphrase' => ! empty($data['snmp_priv_passphrase']) ? $data['snmp_priv_passphrase'] : ($existing['priv_passphrase'] ?? null),
            ]);
        }
    }

    private function notifyPollerConfigReload(): void
    {
        try {
            Redis::publish(
                config('netra.redis_channels.config_reload', 'netra:config_reload'),
                json_encode(['timestamp' => now()->toIso8601String()], JSON_THROW_ON_ERROR)
            );
        } catch (Throwable) {
            // Non-blocking if Redis is unavailable in local dev/test
        }
    }
}
