<?php

namespace App\Services;

use App\Jobs\DispatchAlertNotificationsJob;
use App\Models\Alert;
use App\Models\ServiceProbe;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

class ProbeRunnerService
{
    /**
     * Execute all active Service Probes and evaluate alerting transitions.
     *
     * @return array{checked: int, up: int, warning: int, critical: int}
     */
    public function runAllActiveProbes(bool $dispatchImmediately = false): array
    {
        $probes = ServiceProbe::query()->where('is_active', true)->get();
        $counts = ['checked' => 0, 'up' => 0, 'warning' => 0, 'critical' => 0];

        foreach ($probes as $probe) {
            $updated = $this->runProbe($probe, $dispatchImmediately);
            $counts['checked']++;
            if (isset($counts[$updated->status])) {
                $counts[$updated->status]++;
            }
        }

        return $counts;
    }

    public function runProbe(ServiceProbe $probe, bool $dispatchImmediately = false): ServiceProbe
    {
        $outcome = match ($probe->probe_type) {
            'ssl_cert' => $this->executeSslProbe($probe),
            'http' => $this->executeHttpProbe($probe),
            'tcp_service' => $this->executeTcpProbe($probe),
            'dns' => $this->executeDnsProbe($probe),
            'proxmox_api' => $this->executeProxmoxProbe($probe),
            'hardware_sensor' => $this->executeHardwareSensorProbe($probe),
            default => [
                'status' => 'unknown',
                'latency_ms' => null,
                'message' => 'ไม่รู้จักประเภท Probe: '.$probe->probe_type,
                'metrics' => [],
            ],
        };

        $probe->fill([
            'status' => $outcome['status'],
            'latency_ms' => $outcome['latency_ms'] ?? null,
            'ssl_expires_at' => $outcome['ssl_expires_at'] ?? $probe->ssl_expires_at,
            'ssl_days_remaining' => array_key_exists('ssl_days_remaining', $outcome)
                ? $outcome['ssl_days_remaining']
                : $probe->ssl_days_remaining,
            'ssl_issuer' => $outcome['ssl_issuer'] ?? $probe->ssl_issuer,
            'metrics' => $outcome['metrics'] ?? $probe->metrics,
            'last_message' => $outcome['message'] ?? null,
            'last_checked_at' => now(),
        ]);
        $probe->save();

        $this->syncProbeAlert($probe, $dispatchImmediately);

        return $probe;
    }

    private function executeSslProbe(ServiceProbe $probe): array
    {
        $host = preg_replace('#^https?://#i', '', trim($probe->target)) ?? $probe->target;
        $host = explode('/', $host)[0];
        $port = $probe->port ?: 443;

        $start = microtime(true);
        $context = stream_context_create([
            'ssl' => [
                'capture_peer_cert' => true,
                'verify_peer' => false,
                'verify_peer_name' => false,
                'SNI_enabled' => true,
                'peer_name' => $host,
            ],
        ]);

        $client = @stream_socket_client(
            "ssl://{$host}:{$port}",
            $errno,
            $errstr,
            4.0,
            STREAM_CLIENT_CONNECT,
            $context
        );

        $latencyMs = round((microtime(true) - $start) * 1000, 2);

        if (! $client) {
            return [
                'status' => 'critical',
                'latency_ms' => null,
                'message' => "เชื่อมต่อ TLS {$host}:{$port} ไม่สำเร็จ ({$errstr})",
                'metrics' => ['port' => $port],
            ];
        }

        $params = stream_context_get_params($client);
        fclose($client);

        $certResource = $params['options']['ssl']['peer_certificate'] ?? null;
        if (! $certResource) {
            return [
                'status' => 'critical',
                'latency_ms' => $latencyMs,
                'message' => "ไม่พบใบรับรอง SSL จาก {$host}:{$port}",
                'metrics' => ['port' => $port],
            ];
        }

        $parsed = openssl_x509_parse($certResource);
        if (! is_array($parsed) || empty($parsed['validTo_time_t'])) {
            return [
                'status' => 'critical',
                'latency_ms' => $latencyMs,
                'message' => 'ไม่สามารถอ่านวันหมดอายุใบรับรอง X.509 ได้',
                'metrics' => ['port' => $port],
            ];
        }

        $expiresAt = Carbon::createFromTimestampUTC((int) $parsed['validTo_time_t']);
        $daysRemaining = (int) floor((time() - (int) $parsed['validTo_time_t']) * -1 / 86400);
        $issuer = (string) ($parsed['issuer']['O'] ?? $parsed['issuer']['CN'] ?? 'Unknown CA');
        $subjectCn = (string) ($parsed['subject']['CN'] ?? $host);

        $status = 'up';
        if ($daysRemaining <= $probe->critical_days_before_expiry) {
            $status = 'critical';
        } elseif ($daysRemaining <= $probe->warn_days_before_expiry) {
            $status = 'warning';
        }

        $msg = $daysRemaining < 0
            ? sprintf('ใบรับรอง SSL หมดอายุแล้ว %d วัน (%s)', abs($daysRemaining), $expiresAt->format('Y-m-d'))
            : sprintf('ใบรับรอง SSL เหลืออายุ %d วัน (หมดอายุ %s · ผู้ออก: %s)', $daysRemaining, $expiresAt->format('Y-m-d'), $issuer);

        return [
            'status' => $status,
            'latency_ms' => $latencyMs,
            'ssl_expires_at' => $expiresAt,
            'ssl_days_remaining' => $daysRemaining,
            'ssl_issuer' => $issuer,
            'message' => $msg,
            'metrics' => [
                'subject_cn' => $subjectCn,
                'issuer' => $issuer,
                'days_remaining' => $daysRemaining,
            ],
        ];
    }

    private function executeHttpProbe(ServiceProbe $probe): array
    {
        $url = str_starts_with($probe->target, 'http')
            ? $probe->target
            : 'https://'.$probe->target;

        $start = microtime(true);
        try {
            $resp = Http::withoutVerifying()->timeout(5)->get($url);
            $latencyMs = round((microtime(true) - $start) * 1000, 2);
            $code = $resp->status();

            $status = $code < 400 ? 'up' : ($code < 500 ? 'warning' : 'critical');

            return [
                'status' => $status,
                'latency_ms' => $latencyMs,
                'message' => "HTTP {$code} ({$latencyMs} ms)",
                'metrics' => ['http_status' => $code],
            ];
        } catch (Throwable $e) {
            return [
                'status' => 'critical',
                'latency_ms' => null,
                'message' => 'HTTP Probe ล้มเหลว: '.$e->getMessage(),
                'metrics' => ['http_status' => 0],
            ];
        }
    }

    private function executeTcpProbe(ServiceProbe $probe): array
    {
        $host = trim($probe->target);
        $port = $probe->port ?: 80;

        $start = microtime(true);
        $sock = @stream_socket_client("tcp://{$host}:{$port}", $errno, $errstr, 3.0);
        $latencyMs = round((microtime(true) - $start) * 1000, 2);

        if (! $sock) {
            return [
                'status' => 'critical',
                'latency_ms' => null,
                'message' => "พอร์ต TCP {$host}:{$port} ไม่ตอบสนอง ({$errstr})",
                'metrics' => ['tcp_port' => $port, 'connected' => false],
            ];
        }

        fclose($sock);

        return [
            'status' => $latencyMs >= 500 ? 'warning' : 'up',
            'latency_ms' => $latencyMs,
            'message' => "TCP พอร์ต {$port} พร้อมใช้งาน ({$latencyMs} ms)",
            'metrics' => ['tcp_port' => $port, 'connected' => true],
        ];
    }

    private function executeDnsProbe(ServiceProbe $probe): array
    {
        $cfg = $probe->getDecryptedConfig();
        $lookupHost = (string) ($cfg['query_domain'] ?? 'google.com');
        $dnsServer = trim($probe->target);
        $port = $probe->port ?: 53;

        $start = microtime(true);

        // Verify DNS server port reachability if target is an IP address
        if (filter_var($dnsServer, FILTER_VALIDATE_IP)) {
            $sock = @stream_socket_client("tcp://{$dnsServer}:{$port}", $errno, $errstr, 2.5);
            if (! $sock) {
                return [
                    'status' => 'critical',
                    'latency_ms' => null,
                    'message' => "DNS Server {$dnsServer}:{$port} ไม่ตอบสนอง ({$errstr})",
                    'metrics' => ['query_domain' => $lookupHost],
                ];
            }
            fclose($sock);
        }

        $records = @dns_get_record(filter_var($dnsServer, FILTER_VALIDATE_IP) ? $lookupHost : $dnsServer, DNS_A);
        $latencyMs = round((microtime(true) - $start) * 1000, 2);

        if (empty($records)) {
            return [
                'status' => 'warning',
                'latency_ms' => $latencyMs,
                'message' => "DNS ตอบสนองแต่ไม่พบระเบียน A สำหรับ {$lookupHost}",
                'metrics' => ['query_domain' => $lookupHost],
            ];
        }

        $resolvedIp = $records[0]['ip'] ?? '';

        return [
            'status' => 'up',
            'latency_ms' => $latencyMs,
            'message' => "DNS Resolve สำเร็จ -> {$resolvedIp} ({$latencyMs} ms)",
            'metrics' => [
                'query_domain' => $lookupHost,
                'resolved_ip' => $resolvedIp,
            ],
        ];
    }

    private function executeProxmoxProbe(ServiceProbe $probe): array
    {
        $host = preg_replace('#^https?://#i', '', trim($probe->target)) ?? $probe->target;
        $port = $probe->port ?: 8006;
        $cfg = $probe->getDecryptedConfig();
        $tokenId = (string) ($cfg['api_token_id'] ?? '');
        $tokenSecret = (string) ($cfg['api_token_secret'] ?? '');

        $url = "https://{$host}:{$port}/api2/json/nodes";
        $start = microtime(true);

        try {
            $req = Http::withoutVerifying()->timeout(5);
            if ($tokenId !== '' && $tokenSecret !== '') {
                $req = $req->withHeaders([
                    'Authorization' => "PVEAPIToken={$tokenId}={$tokenSecret}",
                ]);
            }

            $resp = $req->get($url);
            $latencyMs = round((microtime(true) - $start) * 1000, 2);

            if (! $resp->successful()) {
                return [
                    'status' => 'critical',
                    'latency_ms' => $latencyMs,
                    'message' => "Proxmox API HTTP {$resp->status()}",
                    'metrics' => ['http_status' => $resp->status()],
                ];
            }

            $nodes = $resp->json('data', []);
            $firstNode = $nodes[0] ?? [];
            $cpuPct = isset($firstNode['cpu']) ? round(((float) $firstNode['cpu']) * 100, 1) : 0.0;
            $maxMem = max(1, (int) ($firstNode['maxmem'] ?? 1));
            $memPct = isset($firstNode['mem']) ? round(((int) $firstNode['mem'] / $maxMem) * 100, 1) : 0.0;
            $nodeStatus = (string) ($firstNode['status'] ?? 'online');

            $status = $nodeStatus !== 'online'
                ? 'critical'
                : (($cpuPct >= 90 || $memPct >= 90) ? 'warning' : 'up');

            return [
                'status' => $status,
                'latency_ms' => $latencyMs,
                'message' => "Proxmox Node {$nodeStatus} · CPU {$cpuPct}% · RAM {$memPct}%",
                'metrics' => [
                    'node_count' => count($nodes),
                    'cpu_pct' => $cpuPct,
                    'mem_pct' => $memPct,
                    'node_status' => $nodeStatus,
                ],
            ];
        } catch (Throwable $e) {
            return [
                'status' => 'critical',
                'latency_ms' => null,
                'message' => 'เชื่อมต่อ Proxmox VE API ไม่สำเร็จ: '.$e->getMessage(),
                'metrics' => [],
            ];
        }
    }

    private function executeHardwareSensorProbe(ServiceProbe $probe): array
    {
        $host = trim($probe->target);
        $port = $probe->port ?: 161;
        $cfg = $probe->getDecryptedConfig();
        $community = (string) ($cfg['snmp_community'] ?? 'public');

        if (! extension_loaded('snmp')) {
            return [
                'status' => $probe->status !== 'unknown' ? $probe->status : 'warning',
                'latency_ms' => null,
                'message' => 'ต้องการ ext-snmp (ทำงานใน Docker netra-web/netra-queue)',
                'metrics' => $probe->metrics ?? [],
            ];
        }

        $start = microtime(true);
        if (function_exists('snmp_set_valueretrieval')) {
            @snmp_set_valueretrieval(SNMP_VALUE_PLAIN);
        }

        // Dell iDRAC9 Inlet Temp (0.1 °C), PSU Status (3=ok), Fan Status (3=ok)
        $rawTemp = @snmp2_get("{$host}:{$port}", $community, '1.3.6.1.4.1.674.10892.5.4.700.20.1.6.1.1', 1_500_000, 1);
        $latencyMs = round((microtime(true) - $start) * 1000, 2);

        if ($rawTemp === false) {
            return [
                'status' => 'critical',
                'latency_ms' => null,
                'message' => "ไม่พบการตอบสนอง SNMP Hardware Sensor จาก {$host}:{$port}",
                'metrics' => [],
            ];
        }

        $tempC = round(((int) $rawTemp) / 10.0, 1);
        $rawPsu = @snmp2_get("{$host}:{$port}", $community, '1.3.6.1.4.1.674.10892.5.4.200.10.1.9.1', 1_500_000, 1);
        $rawFan = @snmp2_get("{$host}:{$port}", $community, '1.3.6.1.4.1.674.10892.5.4.200.10.1.41.1', 1_500_000, 1);

        $psuOk = $rawPsu === false || (int) $rawPsu === 3;
        $fanOk = $rawFan === false || (int) $rawFan === 3;

        $status = (! $psuOk || ! $fanOk || $tempC >= 42.0)
            ? 'critical'
            : ($tempC >= 36.0 ? 'warning' : 'up');

        return [
            'status' => $status,
            'latency_ms' => $latencyMs,
            'message' => sprintf(
                'Inlet Temp %.1f °C · PSU %s · Fan %s',
                $tempC,
                $psuOk ? 'OK' : 'DEGRADED',
                $fanOk ? 'OK' : 'WARN'
            ),
            'metrics' => [
                'temp_celsius' => $tempC,
                'psu_status' => $psuOk ? 'ok' : 'degraded',
                'fan_status' => $fanOk ? 'ok' : 'degraded',
            ],
        ];
    }

    private function syncProbeAlert(ServiceProbe $probe, bool $dispatchImmediately): void
    {
        $fp = "probe:{$probe->id}";
        $ruleType = $probe->probe_type === 'ssl_cert' ? 'ssl_expiry' : 'service_probe';

        if (in_array($probe->status, ['critical', 'warning'], true)) {
            $existing = Alert::query()
                ->where('fingerprint', $fp)
                ->whereIn('status', ['open', 'acknowledged'])
                ->first();

            if (! $existing) {
                $alert = Alert::create([
                    'fingerprint' => $fp,
                    'device_id' => $probe->device_id,
                    'link_id' => null,
                    'severity' => $probe->status,
                    'rule_type' => $ruleType,
                    'message' => "[{$probe->name}] {$probe->last_message}",
                    'metadata' => [
                        'probe_id' => $probe->id,
                        'probe_type' => $probe->probe_type,
                        'target' => $probe->target,
                        'ssl_days_remaining' => $probe->ssl_days_remaining,
                    ],
                    'status' => 'open',
                    'triggered_at' => now(),
                ]);

                if ($dispatchImmediately) {
                    DispatchAlertNotificationsJob::dispatchSync('triggered', [$alert->id]);
                } else {
                    DispatchAlertNotificationsJob::dispatch('triggered', [$alert->id]);
                }
            }
            return;
        }

        if ($probe->status === 'up') {
            $openAlert = Alert::query()
                ->where('fingerprint', $fp)
                ->whereIn('status', ['open', 'acknowledged'])
                ->first();

            if ($openAlert) {
                $resolvedAt = now();
                $downtime = app(AlertEvaluator::class)->formatDowntime($openAlert->triggered_at, $resolvedAt);
                $openAlert->update([
                    'status' => 'resolved',
                    'resolved_at' => $resolvedAt,
                ]);

                if ($dispatchImmediately) {
                    DispatchAlertNotificationsJob::dispatchSync('resolved', [$openAlert->id], $downtime);
                } else {
                    DispatchAlertNotificationsJob::dispatch('resolved', [$openAlert->id], $downtime);
                }
            }
        }
    }
}
