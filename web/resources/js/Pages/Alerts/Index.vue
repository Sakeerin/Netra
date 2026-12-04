<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    AlertTriangle,
    Bell,
    Check,
    CheckCheck,
    CheckCircle2,
    Crosshair,
    History,
    ShieldAlert,
} from 'lucide-vue-next';

interface AlertRow {
    id: number;
    fingerprint: string;
    device_id: number | null;
    device_name: string | null;
    device_ip: string | null;
    link_id: number | null;
    severity: 'critical' | 'warning' | 'info';
    rule_type: string;
    message: string;
    status: 'open' | 'acknowledged' | 'resolved';
    triggered_at: string | null;
    acknowledged_at: string | null;
    resolved_at: string | null;
}

interface DeliveryLogRow {
    id: number;
    alert_id: number | null;
    channel_name: string;
    event_type: string;
    target_id: string | null;
    retry_key: string;
    status: string;
    http_status: number | null;
    provider_request_id: string | null;
    error_message: string | null;
    sent_at: string | null;
}

const props = defineProps<{
    alerts: AlertRow[];
    counts: {
        open: number;
        acknowledged: number;
        resolved: number;
        critical_open: number;
    };
    deliveryLogs: DeliveryLogRow[];
    filters: {
        status: string;
        severity: string;
    };
}>();

const activeTab = ref<'alerts' | 'logs'>('alerts');
const statusFilter = ref(props.filters.status || 'all');
const severityFilter = ref(props.filters.severity || 'all');

function applyFilter() {
    router.get(
        '/alerts',
        {
            status: statusFilter.value !== 'all' ? statusFilter.value : undefined,
            severity: severityFilter.value !== 'all' ? severityFilter.value : undefined,
        },
        { preserveState: true, preserveScroll: true }
    );
}

function acknowledge(id: number) {
    router.post(`/alerts/${id}/acknowledge`, {}, { preserveScroll: true });
}

function resolve(id: number) {
    router.post(`/alerts/${id}/resolve`, {}, { preserveScroll: true });
}

function acknowledgeAll() {
    router.post('/alerts/acknowledge-all', {}, { preserveScroll: true });
}

function formatDate(iso: string | null): string {
    if (!iso) return '—';
    return new Date(iso).toLocaleString('th-TH', { hour12: false });
}
</script>

<template>
    <Head title="การแจ้งเตือน (NOC Alerts)" />

    <AppLayout title="ศูนย์แจ้งเตือนเหตุขัดข้อง (NOC Alerts &amp; LINE Delivery Logs)">
        <div class="space-y-5">
            <!-- KPI Strip -->
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                <div class="bg-[#111827] border border-slate-800 rounded-xl p-4 flex items-center justify-between">
                    <div>
                        <div class="text-xs text-slate-400">เหตุขัดข้องที่เปิดอยู่ (Open)</div>
                        <div class="text-2xl font-bold mt-1" :class="counts.open > 0 ? 'text-rose-400' : 'text-slate-100'">
                            {{ counts.open }}
                        </div>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-rose-500/15 border border-rose-500/30 flex items-center justify-center text-rose-400">
                        <ShieldAlert class="w-5 h-5" />
                    </div>
                </div>

                <div class="bg-[#111827] border border-slate-800 rounded-xl p-4 flex items-center justify-between">
                    <div>
                        <div class="text-xs text-slate-400">ระดับวิกฤต (Critical Open)</div>
                        <div class="text-2xl font-bold text-amber-400 mt-1">{{ counts.critical_open }}</div>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-amber-500/15 border border-amber-500/30 flex items-center justify-center text-amber-400">
                        <AlertTriangle class="w-5 h-5" />
                    </div>
                </div>

                <div class="bg-[#111827] border border-slate-800 rounded-xl p-4 flex items-center justify-between">
                    <div>
                        <div class="text-xs text-slate-400">รับทราบแล้ว (Acknowledged)</div>
                        <div class="text-2xl font-bold text-sky-400 mt-1">{{ counts.acknowledged }}</div>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-sky-500/15 border border-sky-500/30 flex items-center justify-center text-sky-400">
                        <Bell class="w-5 h-5" />
                    </div>
                </div>

                <div class="bg-[#111827] border border-slate-800 rounded-xl p-4 flex items-center justify-between">
                    <div>
                        <div class="text-xs text-slate-400">แก้ไขแล้ว (Resolved)</div>
                        <div class="text-2xl font-bold text-emerald-400 mt-1">{{ counts.resolved }}</div>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-emerald-500/15 border border-emerald-500/30 flex items-center justify-center text-emerald-400">
                        <CheckCircle2 class="w-5 h-5" />
                    </div>
                </div>
            </div>

            <!-- Tabs & Filters -->
            <div class="bg-[#111827] border border-slate-800 rounded-xl p-3 flex flex-wrap items-center justify-between gap-3 text-xs">
                <div class="flex flex-wrap items-center gap-2.5">
                    <div class="inline-flex rounded-lg bg-slate-950 p-0.5 border border-slate-800">
                        <button
                            type="button"
                            class="px-3 py-1.5 rounded-md font-semibold transition"
                            :class="activeTab === 'alerts' ? 'bg-slate-100 text-slate-950' : 'text-slate-400 hover:text-slate-200'"
                            @click="activeTab = 'alerts'"
                        >
                            รายการแจ้งเตือน ({{ alerts.length }})
                        </button>
                        <button
                            type="button"
                            class="px-3 py-1.5 rounded-md font-semibold transition inline-flex items-center gap-1.5"
                            :class="activeTab === 'logs' ? 'bg-slate-100 text-slate-950' : 'text-slate-400 hover:text-slate-200'"
                            @click="activeTab = 'logs'"
                        >
                            <History class="w-3.5 h-3.5" />
                            <span>ประวัติการส่ง LINE / Webhook ({{ deliveryLogs.length }})</span>
                        </button>
                    </div>

                    <template v-if="activeTab === 'alerts'">
                        <select
                            v-model="statusFilter"
                            class="px-3 py-1.5 rounded-lg bg-slate-950 border border-slate-800 text-slate-200"
                            @change="applyFilter"
                        >
                            <option value="all">ทุกสถานะ</option>
                            <option value="open">Open (ยังไม่รับทราบ)</option>
                            <option value="acknowledged">Acknowledged (กำลังดำเนินการ)</option>
                            <option value="resolved">Resolved (ปกติแล้ว)</option>
                        </select>

                        <select
                            v-model="severityFilter"
                            class="px-3 py-1.5 rounded-lg bg-slate-950 border border-slate-800 text-slate-200"
                            @change="applyFilter"
                        >
                            <option value="all">ทุกระดับความรุนแรง</option>
                            <option value="critical">Critical</option>
                            <option value="warning">Warning</option>
                        </select>
                    </template>
                </div>

                <div class="flex items-center gap-2">
                    <button
                        v-if="counts.open > 0 && activeTab === 'alerts'"
                        type="button"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-sky-600 hover:bg-sky-500 text-white font-semibold transition"
                        @click="acknowledgeAll"
                    >
                        <CheckCheck class="w-4 h-4" />
                        <span>รับทราบทั้งหมด ({{ counts.open }})</span>
                    </button>

                    <Link
                        href="/settings/notifications"
                        class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-200 font-medium transition"
                    >
                        ตั้งค่า LINE Messaging API
                    </Link>
                </div>
            </div>

            <!-- Tab 1: Alerts Table -->
            <div v-if="activeTab === 'alerts'" class="bg-[#111827] border border-slate-800 rounded-xl overflow-hidden shadow-lg">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="border-b border-slate-800 bg-slate-900/80 text-[11px] uppercase tracking-wider text-slate-400">
                                <th class="py-3 px-4">ความรุนแรง</th>
                                <th class="py-3 px-4">สถานะ</th>
                                <th class="py-3 px-4">อุปกรณ์ / รายละเอียดเหตุขัดข้อง</th>
                                <th class="py-3 px-4">เวลาเกิดเหตุ</th>
                                <th class="py-3 px-4 text-right">การจัดการ</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800/80">
                            <tr v-for="alert in alerts" :key="alert.id" class="hover:bg-slate-800/40 transition">
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <span
                                        class="px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase border"
                                        :class="
                                            alert.severity === 'critical'
                                                ? 'bg-rose-500/15 text-rose-300 border-rose-500/40'
                                                : 'bg-amber-500/15 text-amber-300 border-amber-500/40'
                                        "
                                    >
                                        {{ alert.severity }}
                                    </span>
                                </td>

                                <td class="py-3 px-4 whitespace-nowrap">
                                    <span
                                        class="px-2.5 py-0.5 rounded-full text-[11px] font-medium border"
                                        :class="{
                                            'bg-rose-500/10 text-rose-300 border-rose-500/30': alert.status === 'open',
                                            'bg-sky-500/10 text-sky-300 border-sky-500/30': alert.status === 'acknowledged',
                                            'bg-emerald-500/10 text-emerald-300 border-emerald-500/30': alert.status === 'resolved',
                                        }"
                                    >
                                        {{ alert.status }}
                                    </span>
                                </td>

                                <td class="py-3 px-4">
                                    <div class="font-semibold text-slate-100">
                                        {{ alert.device_name || alert.rule_type }}
                                        <span v-if="alert.device_ip" class="font-mono text-[11px] text-slate-400 ml-1">
                                            ({{ alert.device_ip }})
                                        </span>
                                    </div>
                                    <div class="text-slate-300 mt-0.5">{{ alert.message }}</div>
                                </td>

                                <td class="py-3 px-4 whitespace-nowrap font-mono text-[11px] text-slate-400">
                                    <div>{{ formatDate(alert.triggered_at) }}</div>
                                    <div v-if="alert.resolved_at" class="text-emerald-400">
                                        ปกติ: {{ formatDate(alert.resolved_at) }}
                                    </div>
                                </td>

                                <td class="py-3 px-4 whitespace-nowrap text-right">
                                    <div class="inline-flex items-center gap-1.5">
                                        <Link
                                            v-if="alert.device_id"
                                            :href="`/topology?focus_device=${alert.device_id}`"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-[11px] text-slate-200"
                                        >
                                            <Crosshair class="w-3.5 h-3.5 text-emerald-400" />
                                            <span>ผัง</span>
                                        </Link>

                                        <button
                                            v-if="alert.status === 'open'"
                                            type="button"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-sky-500/15 hover:bg-sky-500/25 border border-sky-500/40 text-sky-300 text-[11px]"
                                            @click="acknowledge(alert.id)"
                                        >
                                            <Check class="w-3.5 h-3.5" />
                                            <span>รับทราบ</span>
                                        </button>

                                        <button
                                            v-if="alert.status !== 'resolved'"
                                            type="button"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-500/15 hover:bg-emerald-500/25 border border-emerald-500/40 text-emerald-300 text-[11px]"
                                            @click="resolve(alert.id)"
                                        >
                                            <CheckCircle2 class="w-3.5 h-3.5" />
                                            <span>ปิดงาน</span>
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <tr v-if="alerts.length === 0">
                                <td colspan="5" class="py-10 text-center text-slate-500">
                                    ไม่มีรายการแจ้งเตือนตามตัวกรองที่เลือก
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Tab 2: Alert Delivery Audit Logs -->
            <div v-else class="bg-[#111827] border border-slate-800 rounded-xl overflow-hidden shadow-lg">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="border-b border-slate-800 bg-slate-900/80 text-[11px] uppercase tracking-wider text-slate-400">
                                <th class="py-3 px-4">เวลาส่ง</th>
                                <th class="py-3 px-4">ช่องทาง</th>
                                <th class="py-3 px-4">ประเภทข้อความ</th>
                                <th class="py-3 px-4">Target ID / Retry Key</th>
                                <th class="py-3 px-4">สถานะการส่ง</th>
                                <th class="py-3 px-4">รายละเอียด / Request ID</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800/80">
                            <tr v-for="log in deliveryLogs" :key="log.id" class="hover:bg-slate-800/40">
                                <td class="py-3 px-4 font-mono text-[11px] text-slate-300 whitespace-nowrap">
                                    {{ formatDate(log.sent_at) }}
                                </td>
                                <td class="py-3 px-4 font-semibold text-slate-100 whitespace-nowrap">
                                    {{ log.channel_name }}
                                </td>
                                <td class="py-3 px-4 font-mono uppercase text-[11px] text-slate-300 whitespace-nowrap">
                                    {{ log.event_type }}
                                </td>
                                <td class="py-3 px-4 font-mono text-[11px]">
                                    <div class="text-slate-200 truncate max-w-[200px]">{{ log.target_id || '—' }}</div>
                                    <div class="text-[10px] text-slate-500">retry: {{ log.retry_key.slice(0, 13) }}…</div>
                                </td>
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <span
                                        class="px-2.5 py-0.5 rounded-full text-[11px] font-mono border"
                                        :class="{
                                            'bg-emerald-500/10 text-emerald-300 border-emerald-500/30': log.status === 'sent',
                                            'bg-rose-500/10 text-rose-300 border-rose-500/30': log.status === 'failed',
                                            'bg-slate-800 text-slate-300 border-slate-700': log.status.startsWith('skipped_'),
                                        }"
                                    >
                                        {{ log.status }}
                                        <span v-if="log.http_status">({{ log.http_status }})</span>
                                    </span>
                                </td>
                                <td class="py-3 px-4 text-[11px] text-slate-400 max-w-xs truncate">
                                    {{ log.error_message || (log.provider_request_id ? `LINE Req: ${log.provider_request_id}` : 'OK') }}
                                </td>
                            </tr>
                            <tr v-if="deliveryLogs.length === 0">
                                <td colspan="6" class="py-10 text-center text-slate-500">
                                    ยังไม่มีประวัติการส่งข้อความแจ้งเตือน
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
