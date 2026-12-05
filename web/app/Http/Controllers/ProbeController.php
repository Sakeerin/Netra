<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Models\ServiceProbe;
use App\Services\ProbeRunnerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProbeController extends Controller
{
    public function index(Request $request): Response
    {
        $category = (string) $request->query('category', 'all');

        $query = ServiceProbe::query()
            ->with('device:id,name,ip_address,device_type')
            ->orderByRaw("CASE status WHEN 'critical' THEN 0 WHEN 'warning' THEN 1 WHEN 'up' THEN 2 ELSE 3 END")
            ->orderBy('name');

        if ($category !== 'all' && $category !== '') {
            $query->where('service_category', $category);
        }

        $probes = $query->get()->map(function (ServiceProbe $p) {
            $cfg = $p->getDecryptedConfig();

            return [
                'id' => $p->id,
                'device_id' => $p->device_id,
                'device_name' => $p->device?->name,
                'name' => $p->name,
                'probe_type' => $p->probe_type,
                'service_category' => $p->service_category,
                'target' => $p->target,
                'port' => $p->port,
                'has_secret_config' => $p->hasSecretConfig(),
                'api_token_id_hint' => $cfg['api_token_id'] ?? '',
                'query_domain' => $cfg['query_domain'] ?? 'google.com',
                'warn_days_before_expiry' => $p->warn_days_before_expiry,
                'critical_days_before_expiry' => $p->critical_days_before_expiry,
                'status' => $p->status,
                'latency_ms' => $p->latency_ms,
                'ssl_expires_at' => $p->ssl_expires_at?->format('Y-m-d'),
                'ssl_days_remaining' => $p->ssl_days_remaining,
                'ssl_issuer' => $p->ssl_issuer,
                'metrics' => $p->metrics ?? [],
                'last_message' => $p->last_message,
                'is_active' => $p->is_active,
                'last_checked_at' => $p->last_checked_at?->toIso8601String(),
            ];
        });

        $all = ServiceProbe::query()->get();
        $stats = [
            'total' => $all->count(),
            'up' => $all->where('status', 'up')->count(),
            'warning' => $all->where('status', 'warning')->count(),
            'critical' => $all->where('status', 'critical')->count(),
            'expiring_ssl' => $all->where('probe_type', 'ssl_cert')
                ->filter(fn (ServiceProbe $p) => $p->ssl_days_remaining !== null && $p->ssl_days_remaining <= $p->warn_days_before_expiry)
                ->count(),
        ];

        $devices = Device::query()
            ->orderBy('name')
            ->get(['id', 'name', 'ip_address', 'device_type']);

        return Inertia::render('Probes/Index', [
            'probes' => $probes,
            'stats' => $stats,
            'devices' => $devices,
            'activeCategory' => $category,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateProbe($request);

        $probe = new ServiceProbe([
            'device_id' => ($data['device_id'] ?? null) ?: null,
            'name' => $data['name'],
            'probe_type' => $data['probe_type'],
            'service_category' => $data['service_category'],
            'target' => trim($data['target']),
            'port' => ($data['port'] ?? null) ?: null,
            'warn_days_before_expiry' => (int) ($data['warn_days_before_expiry'] ?? 30),
            'critical_days_before_expiry' => (int) ($data['critical_days_before_expiry'] ?? 7),
            'status' => 'unknown',
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        $probe->setConfig($this->buildSecretConfig($data, []));
        $probe->save();

        return redirect()->route('probes.index')
            ->with('success', "เพิ่มรายการตรวจสอบ {$probe->name} เรียบร้อยแล้ว");
    }

    public function update(Request $request, ServiceProbe $probe): RedirectResponse
    {
        $data = $this->validateProbe($request);
        $existingCfg = $probe->getDecryptedConfig();

        $probe->fill([
            'device_id' => ($data['device_id'] ?? null) ?: null,
            'name' => $data['name'],
            'probe_type' => $data['probe_type'],
            'service_category' => $data['service_category'],
            'target' => trim($data['target']),
            'port' => ($data['port'] ?? null) ?: null,
            'warn_days_before_expiry' => (int) ($data['warn_days_before_expiry'] ?? 30),
            'critical_days_before_expiry' => (int) ($data['critical_days_before_expiry'] ?? 7),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        $probe->setConfig($this->buildSecretConfig($data, $existingCfg));
        $probe->save();

        return redirect()->route('probes.index')
            ->with('success', "บันทึกการแก้ไข {$probe->name} เรียบร้อยแล้ว");
    }

    public function destroy(ServiceProbe $probe): RedirectResponse
    {
        $name = $probe->name;
        $probe->delete();

        return redirect()->route('probes.index')
            ->with('success', "ลบ Probe {$name} เรียบร้อยแล้ว");
    }

    public function runNow(ServiceProbe $probe, ProbeRunnerService $runner): JsonResponse
    {
        $updated = $runner->runProbe($probe);

        return response()->json([
            'ok' => $updated->status === 'up',
            'status' => $updated->status,
            'latency_ms' => $updated->latency_ms,
            'ssl_days_remaining' => $updated->ssl_days_remaining,
            'message' => $updated->last_message,
            'metrics' => $updated->metrics,
        ]);
    }

    public function runAll(ProbeRunnerService $runner): RedirectResponse
    {
        $summary = $runner->runAllActiveProbes();

        return back()->with(
            'success',
            sprintf(
                'สแกนครบ %d รายการแล้ว (ปกติ %d · เฝ้าระวัง %d · วิกฤต %d)',
                $summary['checked'],
                $summary['up'],
                $summary['warning'],
                $summary['critical']
            )
        );
    }

    private function validateProbe(Request $request): array
    {
        return $request->validate([
            'device_id' => ['nullable', 'integer', 'exists:devices,id'],
            'name' => ['required', 'string', 'max:140'],
            'probe_type' => ['required', Rule::in(ServiceProbe::TYPES)],
            'service_category' => ['required', Rule::in(ServiceProbe::CATEGORIES)],
            'target' => ['required', 'string', 'max:255'],
            'port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'warn_days_before_expiry' => ['nullable', 'integer', 'min:1', 'max:365'],
            'critical_days_before_expiry' => ['nullable', 'integer', 'min:1', 'max:180'],
            'api_token_id' => ['nullable', 'string', 'max:160'],
            'api_token_secret' => ['nullable', 'string', 'max:255'],
            'snmp_community' => ['nullable', 'string', 'max:120'],
            'query_domain' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ]);
    }

    private function buildSecretConfig(array $data, array $existing): array
    {
        return array_filter([
            'api_token_id' => ! empty($data['api_token_id']) ? trim($data['api_token_id']) : ($existing['api_token_id'] ?? null),
            'api_token_secret' => ! empty($data['api_token_secret']) ? trim($data['api_token_secret']) : ($existing['api_token_secret'] ?? null),
            'snmp_community' => ! empty($data['snmp_community']) ? trim($data['snmp_community']) : ($existing['snmp_community'] ?? null),
            'query_domain' => ! empty($data['query_domain']) ? trim($data['query_domain']) : ($existing['query_domain'] ?? null),
        ], fn ($v) => $v !== null && $v !== '');
    }
}
