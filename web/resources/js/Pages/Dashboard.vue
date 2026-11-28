<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Activity, AlertTriangle, ArrowUpRight, CheckCircle2, Network, Server, WifiOff } from 'lucide-vue-next';

defineProps<{
    summary: {
        total_devices: number;
        managed_devices: number;
        external_devices: number;
        up_devices: number;
        warning_devices: number;
        down_devices: number;
        total_links: number;
        confirmed_links: number;
        estimated_links: number;
        open_alerts: number;
        avg_latency_ms: number;
    };
    topInterfaces: Array<{
        id: number;
        device_name: string;
        device_ip: string;
        if_name: string;
        if_alias: string | null;
        speed_mbps: number;
        in_bps: number;
        out_bps: number;
        util_pct: number;
        oper_status: number;
    }>;
    recentAlerts: Array<{
        id: number;
        severity: string;
        rule_type: string;
        message: string;
        triggered_at: string;
        device?: { id: number; name: string; ip_address: string } | null;
    }>;
    deviceByType: Record<string, number>;
}>();

function formatBps(bps: number): string {
    if (bps >= 1_000_000_000) return `${(bps / 1_000_000_000).toFixed(2)} Gbps`;
    if (bps >= 1_000_000) return `${(bps / 1_000_000).toFixed(1)} Mbps`;
    if (bps >= 1_000) return `${(bps / 1_000).toFixed(1)} Kbps`;
    return `${bps} bps`;
}
</script>

<template>
    <Head title="Dashboard ภาพรวม" />

    <AppLayout title="Dashboard ภาพรวมเครือข่าย (NOC Overview)">
        <div class="space-y-6">
            <!-- Top KPI Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                <div class="bg-[#111827] border border-slate-800 rounded-xl p-4 flex items-center justify-between">
                    <div>
                        <div class="text-xs text-slate-400">อุปกรณ์ทั้งหมด</div>
                        <div class="text-2xl font-bold text-slate-100 mt-1">{{ summary.total_devices }}</div>
                        <div class="text-[11px] text-slate-400 mt-1">
                            Managed {{ summary.managed_devices }} · LLDP นอกระบบ {{ summary.external_devices }}
                        </div>
                    </div>
                    <div class="w-11 h-11 rounded-xl bg-blue-500/15 border border-blue-500/30 flex items-center justify-center text-blue-400">
                        <Server class="w-5 h-5" />
                    </div>
                </div>

                <div class="bg-[#111827] border border-slate-800 rounded-xl p-4 flex items-center justify-between">
                    <div>
                        <div class="text-xs text-slate-400">ออนไลน์ปกติ (Up)</div>
                        <div class="text-2xl font-bold text-emerald-400 mt-1">{{ summary.up_devices }}</div>
                        <div class="text-[11px] text-slate-400 mt-1">
                            Avg Latency: <span class="font-mono text-slate-200">{{ summary.avg_latency_ms }} ms</span>
                        </div>
                    </div>
                    <div class="w-11 h-11 rounded-xl bg-emerald-500/15 border border-emerald-500/30 flex items-center justify-center text-emerald-400">
                        <CheckCircle2 class="w-5 h-5" />
                    </div>
                </div>

                <div class="bg-[#111827] border border-slate-800 rounded-xl p-4 flex items-center justify-between">
                    <div>
                        <div class="text-xs text-slate-400">อุปกรณ์ดับ / เฝ้าระวัง</div>
                        <div class="text-2xl font-bold mt-1" :class="summary.down_devices > 0 ? 'text-rose-400' : 'text-slate-100'">
                            {{ summary.down_devices }}
                            <span class="text-sm font-normal text-amber-400 ml-1">/ {{ summary.warning_devices }} warn</span>
                        </div>
                        <div class="text-[11px] text-slate-400 mt-1">
                            แจ้งเตือนที่เปิดอยู่ {{ summary.open_alerts }} รายการ
                        </div>
                    </div>
                    <div class="w-11 h-11 rounded-xl bg-rose-500/15 border border-rose-500/30 flex items-center justify-center text-rose-400">
                        <WifiOff class="w-5 h-5" />
                    </div>
                </div>

                <div class="bg-[#111827] border border-slate-800 rounded-xl p-4 flex items-center justify-between">
                    <div>
                        <div class="text-xs text-slate-400">สายเชื่อมต่อบนผัง (Links)</div>
                        <div class="text-2xl font-bold text-cyan-400 mt-1">{{ summary.total_links }}</div>
                        <div class="text-[11px] text-slate-400 mt-1">
                            LLDP/CDP {{ summary.confirmed_links }} · MAC+ARP {{ summary.estimated_links }}
                        </div>
                    </div>
                    <div class="w-11 h-11 rounded-xl bg-cyan-500/15 border border-cyan-500/30 flex items-center justify-center text-cyan-400">
                        <Network class="w-5 h-5" />
                    </div>
                </div>
            </div>

            <!-- Two Column Section -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <!-- Top Interfaces Utilization -->
                <div class="lg:col-span-2 bg-[#111827] border border-slate-800 rounded-xl overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-slate-800 flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <Activity class="w-4 h-4 text-emerald-400" />
                            <h2 class="text-sm font-semibold text-slate-100">พอร์ตที่มีการใช้งานทราฟฟิกสูงสุด (64-bit HC Counters)</h2>
                        </div>
                        <Link href="/devices" class="text-xs text-blue-400 hover:text-blue-300 inline-flex items-center gap-1">
                            จัดการอุปกรณ์ <ArrowUpRight class="w-3.5 h-3.5" />
                        </Link>
                    </div>

                    <div class="divide-y divide-slate-800/80">
                        <div
                            v-for="iface in topInterfaces"
                            :key="iface.id"
                            class="px-5 py-3 flex items-center justify-between gap-4 text-xs"
                        >
                            <div class="min-w-0">
                                <div class="font-semibold text-slate-100 truncate">
                                    {{ iface.device_name }}
                                    <span class="font-mono text-emerald-400 ml-1.5">{{ iface.if_name }}</span>
                                </div>
                                <div class="text-slate-400 truncate">
                                    {{ iface.if_alias || iface.device_ip }} · {{ iface.speed_mbps >= 1000 ? `${iface.speed_mbps / 1000}G` : `${iface.speed_mbps}M` }}
                                </div>
                            </div>

                            <div class="text-right shrink-0 space-y-1 w-48">
                                <div class="flex items-center justify-between font-mono text-[11px]">
                                    <span class="text-slate-400">In {{ formatBps(iface.in_bps) }}</span>
                                    <span
                                        class="font-semibold"
                                        :class="iface.util_pct >= 70 ? 'text-amber-400' : 'text-emerald-400'"
                                    >
                                        {{ iface.util_pct }}%
                                    </span>
                                </div>
                                <div class="w-full h-1.5 bg-slate-800 rounded-full overflow-hidden">
                                    <div
                                        class="h-full rounded-full transition-all"
                                        :class="iface.util_pct >= 70 ? 'bg-amber-400' : 'bg-emerald-500'"
                                        :style="{ width: `${Math.min(100, Math.max(3, iface.util_pct))}%` }"
                                    ></div>
                                </div>
                            </div>
                        </div>
                        <div v-if="topInterfaces.length === 0" class="px-5 py-8 text-center text-xs text-slate-500">
                            ยังไม่มีข้อมูล Interface Metrics (รอรอบการดึงข้อมูลจาก Go Poller)
                        </div>
                    </div>
                </div>

                <!-- Active Alerts -->
                <div class="bg-[#111827] border border-slate-800 rounded-xl overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-slate-800 flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <AlertTriangle class="w-4 h-4 text-amber-400" />
                            <h2 class="text-sm font-semibold text-slate-100">เหตุขัดข้องล่าสุด</h2>
                        </div>
                    </div>

                    <div class="p-4 space-y-3">
                        <div
                            v-for="alert in recentAlerts"
                            :key="alert.id"
                            class="p-3 rounded-lg border text-xs space-y-1"
                            :class="
                                alert.severity === 'critical'
                                    ? 'bg-rose-500/10 border-rose-500/30 text-rose-200'
                                    : 'bg-amber-500/10 border-amber-500/30 text-amber-200'
                            "
                        >
                            <div class="flex items-center justify-between font-semibold">
                                <span class="uppercase text-[10px] tracking-wider px-1.5 py-0.5 rounded bg-black/30">
                                    {{ alert.severity }} · {{ alert.rule_type }}
                                </span>
                            </div>
                            <p class="text-slate-200 leading-relaxed">{{ alert.message }}</p>
                        </div>
                        <div v-if="recentAlerts.length === 0" class="py-8 text-center text-xs text-slate-500">
                            ไม่พบเหตุขัดข้องในขณะนี้ ระบบทำงานปกติ
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
