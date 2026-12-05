<?php

namespace App\Services\Notifications;

use App\Models\Alert;
use App\Models\NotificationChannel;
use Illuminate\Support\Collection;

class LineFlexBuilder
{
    public function buildTriggeredAlert(Alert $alert): array
    {
        $alert->loadMissing(['device', 'link.sourceDevice', 'link.targetDevice', 'link.sourceInterface', 'link.targetInterface']);

        $isCritical = $alert->severity === 'critical';
        $headerBg = $isCritical ? '#EF4444' : '#F59E0B';
        $headerTitle = $isCritical ? '🚨 NETRA CRITICAL ALERT' : '⚠️ NETRA WARNING ALERT';
        $subColor = $isCritical ? '#FEE2E2' : '#FEF3C7';
        $subtitle = $this->ruleTitle($alert->rule_type);

        $deviceName = $alert->device?->name
            ?? $alert->link?->sourceDevice?->name
            ?? 'Netra Monitored Node';

        $ipAddress = $alert->device?->ip_address
            ?? $alert->link?->sourceDevice?->ip_address
            ?? ($alert->metadata['ip_address'] ?? '—');

        $rows = [
            $this->kvRow('IP Address', (string) $ipAddress, true),
        ];

        if ($alert->link) {
            $srcPort = $alert->link->sourceInterface?->if_name ?? 'port';
            $dstPort = $alert->link->targetInterface?->if_name ?? 'port';
            $dstName = $alert->link->targetDevice?->name ?? 'Neighbor';
            $rows[] = $this->kvRow('Link / Port', "{$srcPort} ↔ {$dstPort} ({$dstName})");

            $spd = $alert->link->speed_mbps >= 1000
                ? ($alert->link->speed_mbps / 1000).' Gbps'
                : $alert->link->speed_mbps.' Mbps';
            if ($alert->link->is_lag) {
                $spd .= " (LAG {$alert->link->lag_member_active}/{$alert->link->lag_member_total})";
            } elseif ($alert->link->sourceInterface?->is_uplink) {
                $spd .= ' (Uplink)';
            }
            $rows[] = $this->kvRow('Speed', $spd, true, $isCritical ? '#DC2626' : '#D97706');
        }

        if (isset($alert->metadata['util_pct'])) {
            $rows[] = $this->kvRow('Utilization', $alert->metadata['util_pct'].'%', true, '#D97706');
        }
        if (isset($alert->metadata['errors_delta'])) {
            $rows[] = $this->kvRow('Port Errors', $alert->metadata['errors_delta'].' errors/min', true, '#D97706');
        }

        $timeStr = ($alert->triggered_at ?? now())
            ->timezone(config('app.timezone', 'Asia/Bangkok'))
            ->format('d/m/Y H:i:s (+07)');
        $rows[] = $this->kvRow('เวลาเกิดเหตุ', $timeStr);

        $focusDeviceId = $alert->device_id ?? $alert->link?->src_device_id;
        $diagramUrl = rtrim((string) config('app.url', 'http://localhost:8000'), '/').'/topology'
            .($focusDeviceId ? '?focus_device='.$focusDeviceId : '');

        return [
            'type' => 'flex',
            'altText' => sprintf('[%s] %s: %s', strtoupper($alert->severity), $subtitle, $deviceName),
            'contents' => [
                'type' => 'bubble',
                'size' => 'mega',
                'header' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'backgroundColor' => $headerBg,
                    'paddingAll' => '14px',
                    'contents' => [
                        [
                            'type' => 'text',
                            'text' => $headerTitle,
                            'color' => '#FFFFFF',
                            'weight' => 'bold',
                            'size' => 'sm',
                        ],
                        [
                            'type' => 'text',
                            'text' => $subtitle,
                            'color' => $subColor,
                            'size' => 'xs',
                            'margin' => 'xs',
                        ],
                    ],
                ],
                'body' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'spacing' => 'sm',
                    'paddingAll' => '16px',
                    'contents' => array_merge([
                        [
                            'type' => 'text',
                            'text' => $deviceName,
                            'weight' => 'bold',
                            'size' => 'lg',
                            'color' => '#111827',
                            'wrap' => true,
                        ],
                        [
                            'type' => 'text',
                            'text' => $alert->message,
                            'size' => 'xs',
                            'color' => '#4B5563',
                            'wrap' => true,
                        ],
                    ], $rows),
                ],
                'footer' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'paddingAll' => '12px',
                    'contents' => [
                        [
                            'type' => 'button',
                            'style' => 'primary',
                            'color' => '#0F172A',
                            'height' => 'sm',
                            'action' => [
                                'type' => 'uri',
                                'label' => 'เปิดดูบน Netra Diagram',
                                'uri' => $diagramUrl,
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    public function buildResolvedAlert(Alert $alert, string $downtimeText): array
    {
        $alert->loadMissing(['device', 'link.sourceDevice']);
        $deviceName = $alert->device?->name ?? $alert->link?->sourceDevice?->name ?? 'Netra Device';
        $ipAddress = $alert->device?->ip_address ?? $alert->link?->sourceDevice?->ip_address ?? '—';
        $focusDeviceId = $alert->device_id ?? $alert->link?->src_device_id;

        $diagramUrl = rtrim((string) config('app.url', 'http://localhost:8000'), '/').'/topology'
            .($focusDeviceId ? '?focus_device='.$focusDeviceId : '');

        $resolvedStr = ($alert->resolved_at ?? now())
            ->timezone(config('app.timezone', 'Asia/Bangkok'))
            ->format('d/m/Y H:i:s (+07)');

        return [
            'type' => 'flex',
            'altText' => "[RESOLVED] กลับสู่ภาวะปกติ: {$deviceName} (ล่มนาน {$downtimeText})",
            'contents' => [
                'type' => 'bubble',
                'size' => 'mega',
                'header' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'backgroundColor' => '#10B981',
                    'paddingAll' => '14px',
                    'contents' => [
                        [
                            'type' => 'text',
                            'text' => '✅ RESOLVED (กลับสู่ภาวะปกติ)',
                            'color' => '#FFFFFF',
                            'weight' => 'bold',
                            'size' => 'sm',
                        ],
                        [
                            'type' => 'text',
                            'text' => $this->ruleTitle($alert->rule_type),
                            'color' => '#D1FAE5',
                            'size' => 'xs',
                            'margin' => 'xs',
                        ],
                    ],
                ],
                'body' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'spacing' => 'sm',
                    'paddingAll' => '16px',
                    'contents' => [
                        [
                            'type' => 'text',
                            'text' => $deviceName,
                            'weight' => 'bold',
                            'size' => 'lg',
                            'color' => '#111827',
                        ],
                        $this->kvRow('IP Address', (string) $ipAddress, true),
                        $this->kvRow('ระยะเวลาที่ขัดข้อง', $downtimeText, true, '#059669'),
                        $this->kvRow('เวลาที่กลับมาปกติ', $resolvedStr),
                    ],
                ],
                'footer' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'paddingAll' => '12px',
                    'contents' => [
                        [
                            'type' => 'button',
                            'style' => 'primary',
                            'color' => '#0F172A',
                            'height' => 'sm',
                            'action' => [
                                'type' => 'uri',
                                'label' => 'ตรวจสอบบน Netra Diagram',
                                'uri' => $diagramUrl,
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Build a single anti-storm Summary Flex Message when multiple alerts trigger simultaneously.
     *
     * @param  Collection<int, Alert>  $alerts
     */
    public function buildSummaryAlert(Collection $alerts): array
    {
        $alerts->each(fn (Alert $a) => $a->loadMissing(['device', 'link.sourceDevice']));
        $count = $alerts->count();
        $hasCritical = $alerts->contains(fn (Alert $a) => $a->severity === 'critical');

        // Identify likely root-cause core switch / firewall first
        $rootCandidate = $alerts->first(function (Alert $a) {
            $type = $a->device?->device_type ?? $a->link?->sourceDevice?->device_type;
            return in_array($type, ['switch', 'firewall', 'router'], true);
        });

        $rootName = $rootCandidate?->device?->name
            ?? $rootCandidate?->link?->sourceDevice?->name;

        $hintText = $rootName
            ? "แนะนำตรวจสอบอุปกรณ์หลัก ({$rootName}) เป็นอันดับแรก"
            : 'ตรวจพบเหตุขัดข้องหลายรายการพร้อมกันในระบบเครือข่าย';

        $itemLines = [];
        foreach ($alerts->take(5) as $idx => $a) {
            $name = $a->device?->name ?? $a->link?->sourceDevice?->name ?? $a->fingerprint;
            $badge = $a->severity === 'critical' ? '🔴' : '🟠';
            $itemLines[] = [
                'type' => 'text',
                'text' => sprintf('%d. %s %s — %s', $idx + 1, $badge, $name, $this->ruleTitle($a->rule_type)),
                'size' => 'xs',
                'color' => '#1F2937',
                'wrap' => true,
            ];
        }

        if ($count > 5) {
            $itemLines[] = [
                'type' => 'text',
                'text' => sprintf('...และอีก %d รายการ', $count - 5),
                'size' => 'xs',
                'color' => '#6B7280',
                'weight' => 'bold',
            ];
        }

        $diagramUrl = rtrim((string) config('app.url', 'http://localhost:8000'), '/').'/topology';

        return [
            'type' => 'flex',
            'altText' => "🚨 [ALERT SUMMARY] พบเหตุขัดข้องพร้อมกัน {$count} รายการ — {$hintText}",
            'contents' => [
                'type' => 'bubble',
                'size' => 'mega',
                'header' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'backgroundColor' => $hasCritical ? '#EF4444' : '#F59E0B',
                    'paddingAll' => '14px',
                    'contents' => [
                        [
                            'type' => 'text',
                            'text' => "🚨 พบเหตุขัดข้องพร้อมกัน {$count} รายการ",
                            'color' => '#FFFFFF',
                            'weight' => 'bold',
                            'size' => 'sm',
                        ],
                        [
                            'type' => 'text',
                            'text' => 'Netra Anti-Storm Alert Summary',
                            'color' => '#FEE2E2',
                            'size' => 'xs',
                            'margin' => 'xs',
                        ],
                    ],
                ],
                'body' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'spacing' => 'sm',
                    'paddingAll' => '16px',
                    'contents' => array_merge([
                        [
                            'type' => 'text',
                            'text' => $hintText,
                            'weight' => 'bold',
                            'size' => 'sm',
                            'color' => '#B91C1C',
                            'wrap' => true,
                        ],
                    ], $itemLines),
                ],
                'footer' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'paddingAll' => '12px',
                    'contents' => [
                        [
                            'type' => 'button',
                            'style' => 'primary',
                            'color' => '#0F172A',
                            'height' => 'sm',
                            'action' => [
                                'type' => 'uri',
                                'label' => 'เปิดดูผังเครือข่ายทั้งหมด',
                                'uri' => $diagramUrl,
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    public function buildTestMessage(NotificationChannel $channel): array
    {
        $nowStr = now()->timezone(config('app.timezone', 'Asia/Bangkok'))->format('d/m/Y H:i:s (+07)');
        $diagramUrl = rtrim((string) config('app.url', 'http://localhost:8000'), '/').'/topology';

        return [
            'type' => 'flex',
            'altText' => "[NETRA TEST] ทดสอบการแจ้งเตือนช่องทาง {$channel->name} สำเร็จ",
            'contents' => [
                'type' => 'bubble',
                'size' => 'mega',
                'header' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'backgroundColor' => '#2563EB',
                    'paddingAll' => '14px',
                    'contents' => [
                        [
                            'type' => 'text',
                            'text' => '🔔 NETRA NOC CONNECTION TEST',
                            'color' => '#FFFFFF',
                            'weight' => 'bold',
                            'size' => 'sm',
                        ],
                        [
                            'type' => 'text',
                            'text' => 'ทดสอบเชื่อมต่อ LINE Messaging API สำเร็จ',
                            'color' => '#DBEAFE',
                            'size' => 'xs',
                            'margin' => 'xs',
                        ],
                    ],
                ],
                'body' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'spacing' => 'sm',
                    'paddingAll' => '16px',
                    'contents' => [
                        [
                            'type' => 'text',
                            'text' => $channel->name,
                            'weight' => 'bold',
                            'size' => 'md',
                            'color' => '#111827',
                        ],
                        $this->kvRow('สถานะ', 'เชื่อมต่อพร้อมใช้งาน 100%', true, '#059669'),
                        $this->kvRow('Cooldown', $channel->cooldown_minutes.' นาที'),
                        $this->kvRow('เวลาทดสอบ', $nowStr),
                    ],
                ],
                'footer' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'paddingAll' => '12px',
                    'contents' => [
                        [
                            'type' => 'button',
                            'style' => 'primary',
                            'color' => '#0F172A',
                            'height' => 'sm',
                            'action' => [
                                'type' => 'uri',
                                'label' => 'เปิด Netra NOC Portal',
                                'uri' => $diagramUrl,
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    public function buildWeeklyHealthReportFlex(array $report): array
    {
        $avail = $report['score']['availability_pct'] ?? 100.0;
        $grade = $report['score']['health_grade'] ?? 'A';
        $headerColor = $avail >= 99.0 ? '#059669' : ($avail >= 95.0 ? '#D97706' : '#DC2626');

        $reportUrl = rtrim((string) config('app.url', 'http://localhost:8000'), '/').'/reports/weekly';
        $periodLabel = ($report['period']['start_date'] ?? '').' – '.($report['period']['end_date'] ?? '');

        return [
            'type' => 'flex',
            'altText' => "📊 [Netra Weekly Health Report] ความพร้อมใช้งาน {$avail}% (เกรด {$grade}) รอบ {$periodLabel}",
            'contents' => [
                'type' => 'bubble',
                'size' => 'mega',
                'header' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'backgroundColor' => $headerColor,
                    'paddingAll' => '14px',
                    'contents' => [
                        [
                            'type' => 'text',
                            'text' => '📊 NETRA WEEKLY HEALTH REPORT',
                            'color' => '#FFFFFF',
                            'weight' => 'bold',
                            'size' => 'sm',
                        ],
                        [
                            'type' => 'text',
                            'text' => "สรุปสุขภาพเครือข่ายประจำสัปดาห์ ({$periodLabel})",
                            'color' => '#ECFDF5',
                            'size' => 'xs',
                            'margin' => 'xs',
                        ],
                    ],
                ],
                'body' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'spacing' => 'sm',
                    'paddingAll' => '16px',
                    'contents' => [
                        [
                            'type' => 'text',
                            'text' => "Availability {$avail}% (Grade {$grade})",
                            'weight' => 'bold',
                            'size' => 'lg',
                            'color' => '#111827',
                        ],
                        $this->kvRow(
                            'อุปกรณ์ออนไลน์',
                            sprintf('%d / %d เครื่อง (เฉลี่ย %s ms)', $report['inventory']['up_devices'], $report['inventory']['total_devices'], $report['inventory']['avg_latency_ms']),
                            true
                        ),
                        $this->kvRow(
                            'เหตุขัดข้อง 7 วัน',
                            sprintf('%d ครั้ง (Critical %d · MTTR %s นาที)', $report['incidents']['total_alerts_7d'], $report['incidents']['critical_alerts_7d'], $report['incidents']['mttr_minutes'])
                        ),
                        $this->kvRow(
                            'พอร์ตเสี่ยงเต็ม',
                            sprintf('%d พอร์ต (Uplink/Access ≥65%%)', $report['capacity']['at_risk_count']),
                            $report['capacity']['at_risk_count'] > 0,
                            $report['capacity']['at_risk_count'] > 0 ? '#D97706' : '#059669'
                        ),
                        $this->kvRow(
                            'Probes / SSL',
                            sprintf('ผิดปกติ %d · SSL ใกล้หมดอายุ %d ใบ', $report['probes']['unhealthy_probes'], $report['probes']['expiring_ssl_count']),
                            ($report['probes']['unhealthy_probes'] + $report['probes']['expiring_ssl_count']) > 0,
                            ($report['probes']['unhealthy_probes'] + $report['probes']['expiring_ssl_count']) > 0 ? '#DC2626' : '#059669'
                        ),
                    ],
                ],
                'footer' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'paddingAll' => '12px',
                    'contents' => [
                        [
                            'type' => 'button',
                            'style' => 'primary',
                            'color' => '#0F172A',
                            'height' => 'sm',
                            'action' => [
                                'type' => 'uri',
                                'label' => 'เปิดรายงานฉบับเต็ม / พิมพ์ PDF',
                                'uri' => $reportUrl,
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    private function kvRow(string $label, string $value, bool $bold = false, string $valueColor = '#111827'): array
    {
        return [
            'type' => 'box',
            'layout' => 'baseline',
            'spacing' => 'sm',
            'contents' => [
                [
                    'type' => 'text',
                    'text' => $label,
                    'color' => '#6B7280',
                    'size' => 'xs',
                    'flex' => 3,
                ],
                [
                    'type' => 'text',
                    'text' => $value,
                    'color' => $valueColor,
                    'size' => 'xs',
                    'flex' => 5,
                    'wrap' => true,
                    'weight' => $bold ? 'bold' : 'regular',
                ],
            ],
        ];
    }

    private function ruleTitle(string $ruleType): string
    {
        return match ($ruleType) {
            'device_down' => 'Device Down (อุปกรณ์ไม่ตอบสนอง)',
            'link_down' => 'Uplink Link Down (สายเชื่อมต่อหลุด)',
            'lag_degraded' => 'LAG Degraded (สายในกลุ่มหลุดบางเส้น)',
            'high_util' => 'High Utilization (ทราฟฟิกสูง ≥70%)',
            'port_errors' => 'Port Errors Spike (พบ Error บนพอร์ต)',
            default => ucfirst(str_replace('_', ' ', $ruleType)),
        };
    }
}
