<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    AlertTriangle,
    CheckCircle2,
    Crosshair,
    Gauge,
    Search,
    TrendingDown,
    TrendingUp,
} from 'lucide-vue-next';

interface CapacityItem {
    interface_id: number;
    device_id: number;
    device_name: string;
    device_ip: string | null;
    device_type: string;
    if_name: string;
    if_alias: string | null;
    is_uplink: boolean;
    speed_mbps: number;
    current_util_pct: number;
    avg_util_pct: number;
    p95_util_pct: number;
    peak_util_pct: number;
    headroom_pct: number;
    headroom_mbps: number;
    growth_pct_per_week: number;
    days_to_threshold: number | null;
    risk_level: 'critical' | 'warning' | 'healthy';
    sample_count: number;
}

const props = defineProps<{
    windowDays: number;
    summary: {
        analyzed_ports: number;
        critical_ports: number;
        warning_ports: number;
        avg_headroom_pct: number;
    };
    items: CapacityItem[];
}>();

const search = ref('');
const riskFilter = ref<'all' | 'at_risk' | 'uplink'>('all');

function changeWindow(days: number) {
    router.get('/capacity', { days }, { preserveState: true, preserveScroll: true });
}

const filteredItems = computed(() => {
    return props.items.filter((item) => {
        if (riskFilter.value === 'at_risk' && item.risk_level === 'healthy') {
            return false;
        }
        if (riskFilter.value === 'uplink' && !item.is_uplink) {
            return false;
        }
        if (search.value.trim() !== '') {
            const q = search.value.toLowerCase().trim();
            const hay = `${item.device_name} ${item.device_ip ?? ''} ${item.if_name} ${item.if_alias ?? ''}`.toLowerCase();
            if (!hay.includes(q)) return false;
        }
        return true;
    });
});

function formatBandwidthMbps(mbps: number): string {
    if (mbps >= 1000) return `${(mbps / 1000).toFixed(1)} Gbps`;
    return `${mbps} Mbps`;
}

function formatForecastLabel(item: CapacityItem): string {
    if (item.days_to_threshold === 0) {
        return 'แตะเกณฑ์ 80% แล้ว';
    }
    if (item.days_to_threshold !== null) {
        return `เต็ม 80% ใน ~${item.days_to_threshold} วัน`;
    }
    return '> 90 วัน (เพียงพอ)';
}
</script>

<template>
    <Head title="Capacity & Headroom Forecasting" />

    <AppLayout title="วิเคราะห์ความจุและพยากรณ์แบนด์วิดท์ (Capacity &amp; Headroom Forecasting)">
        <div class="space-y-5">
            <!-- Top KPI Summary -->
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                <div class="bg-[#111827] border border-slate-800 rounded-xl p-4 flex items-center justify-between">
                    <div>
                        <div class="text-xs text-slate-400">พอร์ตที่วิเคราะห์ทั้งหมด</div>
                        <div class="text-2xl font-bold text-slate-100 mt-1">{{ summary.analyzed_ports }}</div>
                        <div class="text-[11px] text-slate-500 mt-0.5">คำนวณย้อนหลัง {{ windowDays }} วัน (P95 + OLS)</div>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-blue-500/15 border border-blue-500/30 flex items-center justify-center text-blue-400">
                        <Gauge class="w-5 h-5" />
                    </div>
                </div>

                <div class="bg-[#111827] border border-slate-800 rounded-xl p-4 flex items-center justify-between">
                    <div>
                        <div class="text-xs text-slate-400">พอร์ตวิกฤต / ใกล้เต็ม (&lt; 14 วัน)</div>
                        <div class="text-2xl font-bold mt-1" :class="summary.critical_ports > 0 ? 'text-rose-400' : 'text-slate-100'">
                            {{ summary.critical_ports }}
                        </div>
                        <div class="text-[11px] text-slate-500 mt-0.5">P95 ≥ 80% หรือแนวโน้มเต็มเร็ว</div>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-rose-500/15 border border-rose-500/30 flex items-center justify-center text-rose-400">
                        <AlertTriangle class="w-5 h-5" />
                    </div>
                </div>

                <div class="bg-[#111827] border border-slate-800 rounded-xl p-4 flex items-center justify-between">
                    <div>
                        <div class="text-xs text-slate-400">เฝ้าระวังวางแผนขยาย (&lt; 45 วัน)</div>
                        <div class="text-2xl font-bold text-amber-400 mt-1">{{ summary.warning_ports }}</div>
                        <div class="text-[11px] text-slate-500 mt-0.5">ควรพิจารณาอัปเกรดความเร็ว / ทำ LACP</div>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-amber-500/15 border border-amber-500/30 flex items-center justify-center text-amber-400">
                        <TrendingUp class="w-5 h-5" />
                    </div>
                </div>

                <div class="bg-[#111827] border border-slate-800 rounded-xl p-4 flex items-center justify-between">
                    <div>
                        <div class="text-xs text-slate-400">Headroom เฉลี่ยทั้งเครือข่าย</div>
                        <div class="text-2xl font-bold text-emerald-400 mt-1">{{ summary.avg_headroom_pct }}%</div>
                        <div class="text-[11px] text-slate-500 mt-0.5">ความจุแบนด์วิดท์คงเหลือเฉลี่ย</div>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-emerald-500/15 border border-emerald-500/30 flex items-center justify-center text-emerald-400">
                        <CheckCircle2 class="w-5 h-5" />
                    </div>
                </div>
            </div>

            <!-- Filter & Time Window Toolbar -->
            <div class="bg-[#111827] border border-slate-800 rounded-xl p-3.5 flex flex-wrap items-center justify-between gap-3 text-xs">
                <div class="flex flex-wrap items-center gap-2.5">
                    <div class="relative w-72">
                        <Search class="w-4 h-4 text-slate-500 absolute left-3 top-1/2 -translate-y-1/2" />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="ค้นหาชื่อสวิตช์, พอร์ต, Alias หรือ IP..."
                            class="w-full pl-9 pr-3 py-1.5 rounded-lg bg-slate-950 border border-slate-800 text-slate-100 placeholder-slate-500 focus:outline-none focus:border-emerald-500"
                        />
                    </div>

                    <div class="inline-flex rounded-lg bg-slate-950 p-0.5 border border-slate-800">
                        <button
                            type="button"
                            class="px-3 py-1 rounded-md font-medium transition"
                            :class="riskFilter === 'all' ? 'bg-slate-800 text-white' : 'text-slate-400 hover:text-slate-200'"
                            @click="riskFilter = 'all'"
                        >
                            ทั้งหมด
                        </button>
                        <button
                            type="button"
                            class="px-3 py-1 rounded-md font-medium transition"
                            :class="riskFilter === 'at_risk' ? 'bg-amber-500/20 text-amber-200' : 'text-slate-400 hover:text-slate-200'"
                            @click="riskFilter = 'at_risk'"
                        >
                            เฉพาะพอร์ตเสี่ยงเต็ม
                        </button>
                        <button
                            type="button"
                            class="px-3 py-1 rounded-md font-medium transition"
                            :class="riskFilter === 'uplink' ? 'bg-blue-500/20 text-blue-200' : 'text-slate-400 hover:text-slate-200'"
                            @click="riskFilter = 'uplink'"
                        >
                            เฉพาะสาย Uplink
                        </button>
                    </div>
                </div>

                <!-- Lookback Window Selector (7d / 30d / 90d) -->
                <div class="flex items-center gap-2">
                    <span class="text-slate-400">กรอบเวลาวิเคราะห์:</span>
                    <div class="inline-flex rounded-lg bg-slate-950 p-0.5 border border-slate-800 font-mono">
                        <button
                            v-for="d in [7, 30, 90]"
                            :key="d"
                            type="button"
                            class="px-2.5 py-1 rounded-md transition"
                            :class="windowDays === d ? 'bg-emerald-600 text-white font-semibold' : 'text-slate-400 hover:text-slate-200'"
                            @click="changeWindow(d)"
                        >
                            {{ d }} วัน
                        </button>
                    </div>
                </div>
            </div>

            <!-- Capacity Forecast Table -->
            <div class="bg-[#111827] border border-slate-800 rounded-xl overflow-hidden shadow-lg">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="border-b border-slate-800 bg-slate-900/80 text-[11px] uppercase tracking-wider text-slate-400">
                                <th class="py-3 px-4">ความเสี่ยง</th>
                                <th class="py-3 px-4">อุปกรณ์ / พอร์ต</th>
                                <th class="py-3 px-4">ความเร็วพอร์ต</th>
                                <th class="py-3 px-4">การใช้งาน P95 / Peak</th>
                                <th class="py-3 px-4">Headroom คงเหลือ</th>
                                <th class="py-3 px-4">อัตราเติบโต/สัปดาห์</th>
                                <th class="py-3 px-4">คาดการณ์แตะ 80%</th>
                                <th class="py-3 px-4 text-right">ผัง</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800/80">
                            <tr v-for="item in filteredItems" :key="item.interface_id" class="hover:bg-slate-800/40 transition">
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <span
                                        class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold border uppercase"
                                        :class="{
                                            'bg-rose-500/15 text-rose-300 border-rose-500/40': item.risk_level === 'critical',
                                            'bg-amber-500/15 text-amber-300 border-amber-500/40': item.risk_level === 'warning',
                                            'bg-emerald-500/10 text-emerald-300 border-emerald-500/30': item.risk_level === 'healthy',
                                        }"
                                    >
                                        {{ item.risk_level }}
                                    </span>
                                </td>

                                <td class="py-3 px-4">
                                    <div class="font-semibold text-slate-100 flex items-center gap-1.5">
                                        <span>{{ item.device_name }}</span>
                                        <span class="font-mono text-sky-300">[{{ item.if_name }}]</span>
                                        <span
                                            v-if="item.is_uplink"
                                            class="text-[10px] px-1.5 py-0.5 rounded bg-blue-500/15 text-blue-300 border border-blue-500/30"
                                        >
                                            Uplink
                                        </span>
                                    </div>
                                    <div class="text-[11px] text-slate-400">
                                        {{ item.if_alias || item.device_ip || '—' }}
                                    </div>
                                </td>

                                <td class="py-3 px-4 font-mono text-slate-200 whitespace-nowrap">
                                    {{ formatBandwidthMbps(item.speed_mbps) }}
                                </td>

                                <td class="py-3 px-4 w-44">
                                    <div class="flex items-center justify-between font-mono text-[11px] mb-1">
                                        <span
                                            class="font-bold"
                                            :class="item.p95_util_pct >= 80 ? 'text-rose-400' : item.p95_util_pct >= 65 ? 'text-amber-400' : 'text-emerald-400'"
                                        >
                                            P95: {{ item.p95_util_pct }}%
                                        </span>
                                        <span class="text-slate-400 text-[10px]">Peak {{ item.peak_util_pct }}%</span>
                                    </div>
                                    <div class="w-full h-1.5 bg-slate-800 rounded-full overflow-hidden">
                                        <div
                                            class="h-full rounded-full"
                                            :class="item.p95_util_pct >= 80 ? 'bg-rose-500' : item.p95_util_pct >= 65 ? 'bg-amber-400' : 'bg-emerald-500'"
                                            :style="{ width: `${Math.min(100, Math.max(4, item.p95_util_pct))}%` }"
                                        ></div>
                                    </div>
                                </td>

                                <td class="py-3 px-4 font-mono whitespace-nowrap">
                                    <div class="text-slate-100 font-semibold">
                                        {{ formatBandwidthMbps(item.headroom_mbps) }}
                                    </div>
                                    <div class="text-[10px] text-slate-400">เหลือ {{ item.headroom_pct }}%</div>
                                </td>

                                <td class="py-3 px-4 font-mono whitespace-nowrap">
                                    <span
                                        v-if="item.growth_pct_per_week > 0.05"
                                        class="inline-flex items-center gap-1 text-amber-300"
                                    >
                                        <TrendingUp class="w-3.5 h-3.5" />
                                        +{{ item.growth_pct_per_week }}% / wk
                                    </span>
                                    <span
                                        v-else-if="item.growth_pct_per_week < -0.05"
                                        class="inline-flex items-center gap-1 text-emerald-400"
                                    >
                                        <TrendingDown class="w-3.5 h-3.5" />
                                        {{ item.growth_pct_per_week }}% / wk
                                    </span>
                                    <span v-else class="text-slate-400">คงที่ (~0%)</span>
                                </td>

                                <td class="py-3 px-4 whitespace-nowrap font-medium">
                                    <span
                                        :class="{
                                            'text-rose-400 font-semibold': item.days_to_threshold !== null && item.days_to_threshold <= 14,
                                            'text-amber-300 font-semibold': item.days_to_threshold !== null && item.days_to_threshold > 14 && item.days_to_threshold <= 45,
                                            'text-slate-300': item.days_to_threshold === null || item.days_to_threshold > 45,
                                        }"
                                    >
                                        {{ formatForecastLabel(item) }}
                                    </span>
                                </td>

                                <td class="py-3 px-4 text-right whitespace-nowrap">
                                    <Link
                                        :href="`/topology?focus_device=${item.device_id}`"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-[11px] text-slate-200"
                                    >
                                        <Crosshair class="w-3.5 h-3.5 text-emerald-400" />
                                        <span>ดูโหนด</span>
                                    </Link>
                                </td>
                            </tr>

                            <tr v-if="filteredItems.length === 0">
                                <td colspan="8" class="py-10 text-center text-slate-500">
                                    ไม่พบข้อมูลพอร์ตที่ตรงกับตัวกรอง
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
