<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <title>Netra Weekly Network Health Report ({{ $report['period']['start_date'] }} - {{ $report['period']['end_date'] }})</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&family=Noto+Sans+Thai:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        @page { size: A4; margin: 14mm; }
        * { box-sizing: border-box; }
        body {
            font-family: 'Inter', 'Noto Sans Thai', sans-serif;
            color: #0F172A;
            background: #FFFFFF;
            margin: 0;
            padding: 24px;
            font-size: 12px;
            line-height: 1.5;
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            border-bottom: 2px solid #0F172A;
            padding-bottom: 12px;
            margin-bottom: 18px;
        }
        .brand { font-size: 20px; font-weight: 700; letter-spacing: 0.5px; }
        .sub { color: #475569; font-size: 11px; }
        .grade-box {
            text-align: right;
            padding: 8px 14px;
            border-radius: 8px;
            background: #ECFDF5;
            border: 1px solid #10B981;
        }
        .grade-box .big { font-size: 18px; font-weight: 700; color: #047857; }
        .grid-4 {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 10px;
            margin-bottom: 18px;
        }
        .kpi {
            border: 1px solid #CBD5E1;
            border-radius: 8px;
            padding: 10px 12px;
            background: #F8FAFC;
        }
        .kpi .label { color: #64748B; font-size: 10px; text-transform: uppercase; }
        .kpi .val { font-size: 18px; font-weight: 700; margin-top: 2px; color: #0F172A; }
        h2 {
            font-size: 13px;
            font-weight: 700;
            margin: 18px 0 8px;
            padding-bottom: 4px;
            border-bottom: 1px solid #E2E8F0;
            color: #0F172A;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }
        th, td {
            border: 1px solid #E2E8F0;
            padding: 6px 8px;
            text-align: left;
            font-size: 11px;
        }
        th { background: #F1F5F9; font-weight: 600; color: #334155; }
        .no-print {
            margin-bottom: 16px;
            display: flex;
            gap: 8px;
        }
        .btn {
            padding: 7px 14px;
            border-radius: 6px;
            border: 1px solid #0F172A;
            background: #0F172A;
            color: #FFF;
            font-weight: 600;
            cursor: pointer;
            font-size: 12px;
        }
        @media print {
            body { padding: 0; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <button class="btn" onclick="window.print()">พิมพ์รายงาน / บันทึกเป็น PDF</button>
    </div>

    <div class="header">
        <div>
            <div class="brand">NETRA NOC — รายงานสรุปสุขภาพเครือข่ายรายสัปดาห์</div>
            <div class="sub">ช่วงเวลา: {{ $report['period']['start_date'] }} – {{ $report['period']['end_date'] }} · ออกรายงานเมื่อ {{ $report['period']['generated_at'] }}</div>
        </div>
        <div class="grade-box">
            <div class="sub">Network Availability</div>
            <div class="big">{{ $report['score']['availability_pct'] }}% (Grade {{ $report['score']['health_grade'] }})</div>
        </div>
    </div>

    <div class="grid-4">
        <div class="kpi">
            <div class="label">อุปกรณ์ออนไลน์ / ทั้งหมด</div>
            <div class="val">{{ $report['inventory']['up_devices'] }} / {{ $report['inventory']['total_devices'] }}</div>
            <div class="sub">Avg Latency {{ $report['inventory']['avg_latency_ms'] }} ms</div>
        </div>
        <div class="kpi">
            <div class="label">เหตุขัดข้องรอบ 7 วัน</div>
            <div class="val">{{ $report['incidents']['total_alerts_7d'] }}</div>
            <div class="sub">Critical {{ $report['incidents']['critical_alerts_7d'] }} · MTTR {{ $report['incidents']['mttr_minutes'] }} นาที</div>
        </div>
        <div class="kpi">
            <div class="label">Headroom แบนด์วิดท์เฉลี่ย</div>
            <div class="val">{{ $report['capacity']['avg_headroom_pct'] }}%</div>
            <div class="sub">พอร์ตเสี่ยงเต็ม {{ $report['capacity']['at_risk_count'] }} พอร์ต</div>
        </div>
        <div class="kpi">
            <div class="label">Application &amp; SSL Probes</div>
            <div class="val">{{ $report['probes']['healthy_probes'] }} / {{ $report['probes']['total_probes'] }}</div>
            <div class="sub">SSL ใกล้หมดอายุ {{ $report['probes']['expiring_ssl_count'] }} รายการ</div>
        </div>
    </div>

    <h2>1. พอร์ตที่มีการใช้งานสูงสุดและแนวโน้มความจุ (Top 5 Capacity &amp; Headroom)</h2>
    <table>
        <thead>
            <tr>
                <th>อุปกรณ์</th>
                <th>พอร์ต</th>
                <th>ความเร็ว</th>
                <th>P95 Util</th>
                <th>Headroom คงเหลือ</th>
                <th>อัตราเติบโต/สัปดาห์</th>
                <th>ระดับความเสี่ยง</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['capacity']['top_ports'] as $p)
                <tr>
                    <td>{{ $p['device_name'] }} ({{ $p['device_ip'] ?? '—' }})</td>
                    <td>{{ $p['if_name'] }}</td>
                    <td>{{ $p['speed_mbps'] >= 1000 ? ($p['speed_mbps'] / 1000).' Gbps' : $p['speed_mbps'].' Mbps' }}</td>
                    <td>{{ $p['p95_util_pct'] }}%</td>
                    <td>{{ $p['headroom_pct'] }}%</td>
                    <td>{{ $p['growth_pct_per_week'] }}% / wk</td>
                    <td>{{ strtoupper($p['risk_level']) }}</td>
                </tr>
            @empty
                <tr><td colspan="7">ไม่มีข้อมูลพอร์ต</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>2. อุปกรณ์ที่เกิดเหตุขัดข้องสูงสุดในรอบสัปดาห์ (Top Incident Offenders)</h2>
    <table>
        <thead>
            <tr>
                <th>อุปกรณ์</th>
                <th>IP Address</th>
                <th>จำนวนแจ้งเตือนทั้งหมด</th>
                <th>ระดับ Critical</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['incidents']['top_offenders'] as $off)
                <tr>
                    <td>{{ $off['device_name'] }}</td>
                    <td>{{ $off['ip_address'] ?? '—' }}</td>
                    <td>{{ $off['incident_count'] }}</td>
                    <td>{{ $off['critical_count'] }}</td>
                </tr>
            @empty
                <tr><td colspan="4">ไม่พบเหตุขัดข้องในรอบ 7 วันที่ผ่านมา</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>3. รายการเฝ้าระวัง Application, Hardware Sensor &amp; ใบรับรอง SSL</h2>
    <table>
        <thead>
            <tr>
                <th>ชื่อ Probe</th>
                <th>ประเภท</th>
                <th>เป้าหมาย</th>
                <th>สถานะ</th>
                <th>รายละเอียดล่าสุด</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['probes']['issues'] as $pr)
                <tr>
                    <td>{{ $pr['name'] }}</td>
                    <td>{{ strtoupper($pr['probe_type']) }}</td>
                    <td>{{ $pr['target'] }}</td>
                    <td>{{ strtoupper($pr['status']) }}</td>
                    <td>{{ $pr['last_message'] }}</td>
                </tr>
            @empty
                <tr><td colspan="5">บริการและใบรับรอง SSL ทั้งหมดอยู่ในเกณฑ์ปกติ (100% Healthy)</td></tr>
            @endforelse
        </tbody>
    </table>

    @if($autoPrint)
        <script>
            window.addEventListener('load', function () {
                setTimeout(function () { window.print(); }, 250);
            });
        </script>
    @endif
</body>
</html>
