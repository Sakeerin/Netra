<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    Calendar,
    CheckCircle2,
    FileSpreadsheet,
    Gauge,
    Loader2,
    Printer,
    Send,
    ShieldAlert,
    XCircle,
} from 'lucide-vue-next';

interface WeeklyReportPayload {
    period: {
        days: number;
        start_date: string;
        end_date: string;
        generated_at: string;
    };
    score: {
        availability_pct: number;
        health_grade: string;
    };
    inventory: {
        total_devices: number;
        managed_devices: number;
        up_devices: number;
        warning_devices: number;
        down_devices: number;
        avg_latency_ms: number;
        total_links: number;
        down_links: number;
    };
    incidents: {
        total_alerts_7d: number;
        critical_alerts_7d: number;
        warning_alerts_7d: number;
        resolved_alerts_7d: number;
        open_alerts_now: number;
        mttr_minutes: number;
        top_offenders: Array<{
            device_id: number;
            device_name: string;
            ip_address: string | null;
            incident_count: number;
            critical_count: number;
        }>;
    };
    capacity: {
        avg_headroom_pct: number;
        at_risk_count: number;
        top_ports: Array<{
            interface_id: number;
            device_id: number;
            device_name: string;
            if_name: string;
            speed_mbps: number;
            p95_util_pct: number;
            headroom_pct: number;
            risk_level: string;
        }>;
    };
    probes: {
        total_probes: number;
        healthy_probes: number;
        unhealthy_probes: number;
        expiring_ssl_count: number;
        issues: Array<{
            id: number;
            name: string;
            probe_type: string;
            target: string;
            status: string;
            last_message: string | null;
        }>;
    };
}

const props = defineProps<{
    report: WeeklyReportPayload;
    lineChannels: Array<{ id: number; name: string; is_active: boolean }>;
}>();

const selectedChannelId = ref<string>(
    props.lineChannels[0] ? String(props.lineChannels[0].id) : ''
);
const sendingLine = ref(false);
const feedback = ref<{ ok: boolean; message: string } | null>(null);

function openPrintPdf() {
    window.open('/reports/weekly/export?print=1', '_blank');
}

async function pushReportToLine() {
    sendingLine.value = true;
    feedback.value = null;
    try {
        const { data } = await axios.post('/reports/weekly/send-line', {
            channel_id: selectedChannelId.value ? Number(selectedChannelId.value) : null,
        });
        feedback.value = { ok: Boolean(data.ok), message: data.message };
    } catch (err: unknown) {
        const msg = axios.isAxiosError(err)
            ? (err.response?.data?.message ?? err.message)
            : 'เกิดข้อผิดพลาดในการส่งรายงานเข้า LINE';
        feedback.value = { ok: false, message: msg };
    } finally {
        sendingLine.value = false;
    }
}
</script>

<template>
    <Head title="รายงานสุขภาพเครือข่ายรายสัปดาห์" />

    <AppLayout title="รายงานสุขภาพเครือข่ายรายสัปดาห์ (Weekly Health Report)">
        <div class="space-y-6">
            <!-- Executive Header & Export / LINE Action Bar -->
            <div class="bg-[#111827] border border-slate-800 rounded-2xl p-5 flex flex-wrap items-center justify-between gap-4">
                <div class="space-y-1">
                    <div class="inline-flex items-center gap-2 text-xs text-emerald-400 font-mono">
                        <Calendar class="w-3.5 h-3.5" />
                        <span>รอบรายงาน 7 วัน: {{ report.period.start_date }} – {{ report.period.end_date }}</span>
                        <span class="text-slate-500">· ส่งอัตโนมัติเข้า LINE ทุกวันจันทร์ 08:00 น.</span>
                    </div>
                    <h2 class="text-lg font-bold text-slate-100">
                        Network Availability {{ report.score.availability_pct }}%
                        <span class="ml-2 px-2.5 py-0.5 rounded-lg text-sm bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">
                            Grade {{ report.score.health_grade }}
                        </span>
                    </h2>
                </div>

                <div class="flex flex-wrap items-center gap-2.5 text-xs">
                    <select
                        v-if="lineChannels.length > 0"
                        v-model="selectedChannelId"
                        class="px-3 py-2 rounded-lg bg-slate-950 border border-slate-800 text-slate-200"
                    >
                        <option v-for="ch in lineChannels" :key="ch.id" :value="String(ch.id)">
                            {{ ch.name }}
                        </option>
                    </select>

                    <button
                        type="button"
                        :disabled="sendingLine"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-semibold transition disabled:opacity-50"
                        @click="pushReportToLine"
                    >
                        <Loader2 v-if="sendingLine" class="w-4 h-4 animate-spin" />
                        <Send v-else class="w-4 h-4" />
                        <span>ส่งสรุปเข้า LINE Group ทันที</span>
                    </button>

                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-100 font-semibold transition"
                        @click="openPrintPdf"
                    >
                        <Printer class="w-4 h-4 text-sky-400" />
                        <span>พิมพ์ / บันทึก PDF</span>
                    </button>
                </div>
            </div>

            <!-- Feedback Banner -->
            <div
                v-if="feedback"
                class="p-3.5 rounded-xl border text-xs flex items-center justify-between"
                :class="feedback.ok ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-200' : 'bg-rose-500/10 border-rose-500/30 text-rose-200'"
            >
                <div class="flex items-center gap-2 font-medium">
                    <CheckCircle2 v-if="feedback.ok" class="w-4 h-4 text-emerald-400" />
                    <XCircle v-else class="w-4 h-4 text-rose-400" />
                    <span>{{ feedback.message }}</span>
                </div>
                <button type="button" class="text-slate-400 hover:text-white" @click="feedback = null">×</button>
            </div>

            <!-- 4 KPI Summary Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 text-xs">
                <div class="bg-[#111827] border border-slate-800 rounded-xl p-4">
                    <div class="text-slate-400">อุปกรณ์ออนไลน์ / ทั้งหมด</div>
                    <div class="text-2xl font-bold text-emerald-400 mt-1">
                        {{ report.inventory.up_devices }} / {{ report.inventory.total_devices }}
                    </div>
                    <div class="text-slate-500 mt-1 font-mono">Avg Latency: {{ report.inventory.avg_latency_ms }} ms</div>
                </div>

                <div class="bg-[#111827] border border-slate-800 rounded-xl p-4">
                    <div class="text-slate-400">เหตุขัดข้องรอบ 7 วัน &amp; MTTR</div>
                    <div class="text-2xl font-bold text-amber-400 mt-1">
                        {{ report.incidents.total_alerts_7d }}
                        <span class="text-sm font-normal text-rose-400">({{ report.incidents.critical_alerts_7d }} crit)</span>
                    </div>
                    <div class="text-slate-500 mt-1 font-mono">เวลาแก้ไขเฉลี่ย (MTTR): {{ report.incidents.mttr_minutes }} นาที</div>
                </div>

                <div class="bg-[#111827] border border-slate-800 rounded-xl p-4">
                    <div class="text-slate-400">Headroom แบนด์วิดท์เฉลี่ย</div>
                    <div class="text-2xl font-bold text-sky-400 mt-1">{{ report.capacity.avg_headroom_pct }}%</div>
                    <div class="text-slate-500 mt-1">พอร์ตเสี่ยงเต็ม {{ report.capacity.at_risk_count }} พอร์ต</div>
                </div>

                <div class="bg-[#111827] border border-slate-800 rounded-xl p-4">
                    <div class="text-slate-400">Application, Sensor &amp; SSL</div>
                    <div class="text-2xl font-bold text-cyan-400 mt-1">
                        {{ report.probes.healthy_probes }} / {{ report.probes.total_probes }}
                    </div>
                    <div class="text-slate-500 mt-1">SSL ใกล้หมดอายุ {{ report.probes.expiring_ssl_count }} รายการ</div>
                </div>
            </div>

            <!-- Detailed Report Sections -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">
                <!-- Top Capacity Utilization -->
                <div class="bg-[#111827] border border-slate-800 rounded-xl overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-slate-800 flex items-center justify-between">
                        <span class="font-bold text-slate-100 flex items-center gap-2">
                            <Gauge class="w-4 h-4 text-sky-400" />
                            Top 5 พอร์ตใช้งานสูงสุด (P95 Utilization)
                        </span>
                        <Link href="/capacity" class="text-blue-400 hover:text-blue-300">ดูพยากรณ์ทั้งหมด →</Link>
                    </div>
                    <div class="divide-y divide-slate-800">
                        <div v-for="p in report.capacity.top_ports" :key="p.interface_id" class="px-5 py-3 flex items-center justify-between">
                            <div>
                                <div class="font-semibold text-slate-100">
                                    {{ p.device_name }} <span class="font-mono text-sky-300">[{{ p.if_name }}]</span>
                                </div>
                                <div class="text-[11px] text-slate-400 font-mono">
                                    {{ p.speed_mbps >= 1000 ? `${p.speed_mbps / 1000} Gbps` : `${p.speed_mbps} Mbps` }} · Headroom {{ p.headroom_pct }}%
                                </div>
                            </div>
                            <span
                                class="font-mono font-bold"
                                :class="p.p95_util_pct >= 70 ? 'text-amber-400' : 'text-emerald-400'"
                            >
                                {{ p.p95_util_pct }}%
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Top Incident Offenders & Probe Warnings -->
                <div class="bg-[#111827] border border-slate-800 rounded-xl overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-slate-800 flex items-center justify-between">
                        <span class="font-bold text-slate-100 flex items-center gap-2">
                            <ShieldAlert class="w-4 h-4 text-amber-400" />
                            จุดเสี่ยงที่ควรตรวจสอบ (Alerts &amp; SSL/Probes)
                        </span>
                        <Link href="/probes" class="text-blue-400 hover:text-blue-300">จัดการ Probes →</Link>
                    </div>
                    <div class="divide-y divide-slate-800">
                        <div
                            v-for="off in report.incidents.top_offenders"
                            :key="`off-${off.device_id}`"
                            class="px-5 py-3 flex items-center justify-between"
                        >
                            <div>
                                <div class="font-semibold text-slate-100">{{ off.device_name }}</div>
                                <div class="text-[11px] font-mono text-slate-400">{{ off.ip_address || '—' }}</div>
                            </div>
                            <span class="px-2.5 py-0.5 rounded-full bg-rose-500/15 text-rose-300 border border-rose-500/30 font-mono">
                                {{ off.incident_count }} เหตุขัดข้อง
                            </span>
                        </div>

                        <div
                            v-for="pr in report.probes.issues"
                            :key="`pr-${pr.id}`"
                            class="px-5 py-3 flex items-center justify-between"
                        >
                            <div class="min-w-0 pr-3">
                                <div class="font-semibold text-slate-100 truncate">{{ pr.name }}</div>
                                <div class="text-[11px] text-slate-400 truncate">{{ pr.last_message || pr.target }}</div>
                            </div>
                            <span
                                class="px-2 py-0.5 rounded-full font-mono uppercase text-[10px] border shrink-0"
                                :class="
                                    pr.status === 'critical'
                                        ? 'bg-rose-500/15 text-rose-300 border-rose-500/30'
                                        : 'bg-amber-500/15 text-amber-300 border-amber-500/30'
                                "
                            >
                                {{ pr.probe_type }} · {{ pr.status }}
                            </span>
                        </div>

                        <div
                            v-if="report.incidents.top_offenders.length === 0 && report.probes.issues.length === 0"
                            class="px-5 py-8 text-center text-slate-500 flex flex-col items-center gap-2"
                        >
                            <FileSpreadsheet class="w-6 h-6 text-emerald-400" />
                            <span>ไม่พบจุดเสี่ยงค้างคาในสัปดาห์นี้</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
