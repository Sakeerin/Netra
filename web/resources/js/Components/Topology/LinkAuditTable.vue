<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { TopologyEdgePayload } from '@/types/topology';
import { ArrowRightLeft, Crosshair, Search } from 'lucide-vue-next';

const props = defineProps<{
    edges: TopologyEdgePayload[];
    initialStatusFilter?: string;
}>();

const emit = defineEmits<{
    (e: 'locate-link', edge: TopologyEdgePayload): void;
}>();

const query = ref('');
const statusFilter = ref(props.initialStatusFilter || 'all');

watch(
    () => props.initialStatusFilter,
    (val) => {
        if (val) statusFilter.value = val;
    }
);

const filteredEdges = computed(() => {
    return props.edges.filter((e) => {
        if (statusFilter.value === 'down' && e.status !== 'down') return false;
        if (statusFilter.value === 'problem' && !['high_util', 'lag_partial', 'stale'].includes(e.status)) return false;
        if (statusFilter.value === 'estimated' && e.confidence !== 'estimated') return false;
        if (statusFilter.value === 'uplink' && !e.is_uplink) return false;

        if (query.value.trim() !== '') {
            const q = query.value.toLowerCase().trim();
            const hay = `${e.src_device_name} ${e.dst_device_name} ${e.src_ip ?? ''} ${e.dst_ip ?? ''} ${e.src_port ?? ''} ${e.dst_port ?? ''} ${e.discovery_protocol}`.toLowerCase();
            if (!hay.includes(q)) return false;
        }
        return true;
    });
});

function formatSpeed(edge: TopologyEdgePayload): string {
    const base = edge.speed_mbps >= 1000 ? `${Math.round(edge.speed_mbps / 1000)} Gbps` : edge.speed_mbps > 0 ? `${edge.speed_mbps} Mbps` : '—';
    if (edge.is_lag) {
        return `${base} (LAG ${edge.lag_member_active}/${edge.lag_member_total})`;
    }
    return base;
}

function statusMeta(status: string) {
    switch (status) {
        case 'down':
            return { label: 'สายหลุด (Down)', cls: 'bg-rose-500/15 text-rose-300 border-rose-500/40' };
        case 'high_util':
            return { label: 'ใช้งานหนัก ≥70%', cls: 'bg-amber-500/15 text-amber-300 border-amber-500/40' };
        case 'lag_partial':
            return { label: 'LAG หลุดบางเส้น', cls: 'bg-orange-500/15 text-orange-300 border-orange-500/40' };
        case 'stale':
            return { label: 'ไม่พบเพื่อนบ้านแล้ว', cls: 'bg-slate-800 text-slate-400 border-slate-700' };
        default:
            return { label: 'ปกติ (Up)', cls: 'bg-emerald-500/10 text-emerald-300 border-emerald-500/30' };
    }
}
</script>

<template>
    <div class="p-4 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <div class="relative w-72">
                    <Search class="w-4 h-4 text-slate-500 absolute left-3 top-1/2 -translate-y-1/2" />
                    <input
                        v-model="query"
                        type="text"
                        placeholder="ค้นหาชื่ออุปกรณ์, พอร์ต, IP หรือโปรโตคอล..."
                        class="w-full pl-9 pr-3 py-1.5 rounded-lg bg-slate-950 border border-slate-800 text-xs text-slate-100 focus:outline-none focus:border-emerald-500"
                    />
                </div>

                <select
                    v-model="statusFilter"
                    class="px-3 py-1.5 rounded-lg bg-slate-950 border border-slate-800 text-xs text-slate-200"
                >
                    <option value="all">ทุกสถานะสาย ({{ edges.length }})</option>
                    <option value="uplink">เฉพาะสาย Uplink หลัก</option>
                    <option value="down">สายหลุด (Down)</option>
                    <option value="problem">ลิงก์มีปัญหา (≥70% / LAG / Stale)</option>
                    <option value="estimated">ตำแหน่งโดยประมาณ (MAC+ARP)</option>
                </select>
            </div>

            <div class="text-xs text-slate-400">
                แสดง <strong class="text-slate-100">{{ filteredEdges.length }}</strong> จาก {{ edges.length }} สายเชื่อมต่อ
            </div>
        </div>

        <div class="bg-[#111827] border border-slate-800 rounded-xl overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b border-slate-800 bg-slate-900/80 text-[11px] uppercase tracking-wider text-slate-400">
                            <th class="py-3 px-4">สถานะสาย</th>
                            <th class="py-3 px-4">ต้นทาง (Source Device / Port)</th>
                            <th class="py-3 px-4 text-center"></th>
                            <th class="py-3 px-4">ปลายทาง (Target Device / Port)</th>
                            <th class="py-3 px-4">ความเร็ว / LAG</th>
                            <th class="py-3 px-4">วิธีค้นพบ</th>
                            <th class="py-3 px-4">Traffic %</th>
                            <th class="py-3 px-4 text-right">ดูบนผัง</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/80">
                        <tr v-for="edge in filteredEdges" :key="edge.id" class="hover:bg-slate-800/40 transition">
                            <td class="py-3 px-4 whitespace-nowrap">
                                <span
                                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-medium border"
                                    :class="statusMeta(edge.status).cls"
                                >
                                    {{ statusMeta(edge.status).label }}
                                </span>
                            </td>

                            <td class="py-3 px-4">
                                <div class="font-semibold text-slate-100">{{ edge.src_device_name }}</div>
                                <div class="text-[11px] font-mono text-slate-400">
                                    {{ edge.src_ip || '—' }}
                                    <span v-if="edge.src_port" class="text-sky-400 ml-1.5">[{{ edge.src_port }}]</span>
                                </div>
                            </td>

                            <td class="py-3 px-2 text-center text-slate-500">
                                <ArrowRightLeft class="w-4 h-4 mx-auto" />
                            </td>

                            <td class="py-3 px-4">
                                <div class="font-semibold text-slate-100">{{ edge.dst_device_name }}</div>
                                <div class="text-[11px] font-mono text-slate-400">
                                    {{ edge.dst_ip || 'External LLDP' }}
                                    <span v-if="edge.dst_port" class="text-emerald-400 ml-1.5">[{{ edge.dst_port }}]</span>
                                </div>
                            </td>

                            <td class="py-3 px-4 whitespace-nowrap font-mono text-slate-200">
                                <div>{{ formatSpeed(edge) }}</div>
                                <span
                                    v-if="edge.is_uplink"
                                    class="text-[10px] px-1.5 py-0.5 rounded bg-blue-500/15 text-blue-300 border border-blue-500/30"
                                >
                                    Uplink
                                </span>
                            </td>

                            <td class="py-3 px-4 whitespace-nowrap">
                                <div class="uppercase font-mono font-semibold text-slate-200 text-[11px]">
                                    {{ edge.discovery_protocol }}
                                </div>
                                <div
                                    class="text-[10px]"
                                    :class="edge.confidence === 'confirmed' ? 'text-emerald-400' : 'text-amber-300'"
                                >
                                    {{ edge.confidence === 'confirmed' ? 'ยืนยันแล้ว (เส้นทึบ)' : 'โดยประมาณ (เส้นประ)' }}
                                </div>
                            </td>

                            <td class="py-3 px-4 whitespace-nowrap w-36">
                                <div class="flex items-center justify-between font-mono text-[11px] mb-1">
                                    <span :class="edge.util_pct >= 70 ? 'text-amber-400 font-bold' : 'text-slate-200'">
                                        {{ edge.util_pct }}%
                                    </span>
                                </div>
                                <div class="w-full h-1.5 bg-slate-800 rounded-full overflow-hidden">
                                    <div
                                        class="h-full rounded-full"
                                        :class="edge.status === 'down' ? 'bg-rose-500' : edge.util_pct >= 70 ? 'bg-amber-400' : 'bg-emerald-500'"
                                        :style="{ width: `${Math.min(100, Math.max(edge.status === 'down' ? 100 : 3, edge.util_pct))}%` }"
                                    ></div>
                                </div>
                            </td>

                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-[11px] text-slate-200 transition"
                                    @click="emit('locate-link', edge)"
                                >
                                    <Crosshair class="w-3.5 h-3.5 text-emerald-400" />
                                    <span>ชี้บนผัง</span>
                                </button>
                            </td>
                        </tr>

                        <tr v-if="filteredEdges.length === 0">
                            <td colspan="8" class="py-10 text-center text-slate-500">
                                ไม่พบรายการสายเชื่อมต่อที่ตรงกับตัวกรอง
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
