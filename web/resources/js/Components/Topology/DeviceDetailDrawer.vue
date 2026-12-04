<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import type { GroupClusterNodeData, TopologyEdgePayload, TopologyNodePayload } from '@/types/topology';
import { Activity, BarChart3, Cable, Layers, Loader2, Server, X } from 'lucide-vue-next';

interface MetricPoint {
    time: string;
    label: string;
    in_bps: number;
    out_bps: number;
    util_pct: number;
    errors: number;
}

interface MetricsResponse {
    interface_id: number | null;
    if_name: string | null;
    speed_mbps: number;
    range: string;
    points: MetricPoint[];
    summary: {
        peak_in_bps: number;
        peak_out_bps: number;
        avg_util_pct: number;
        max_util_pct: number;
    };
}

const props = defineProps<{
    selectedNode: TopologyNodePayload | null;
    selectedCluster: GroupClusterNodeData | null;
    selectedEdge: TopologyEdgePayload | null;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'expand-cluster', clusterId: string): void;
}>();

const timeRange = ref<'1h' | '6h' | '24h'>('1h');
const activeInterfaceId = ref<number | null>(null);
const loadingMetrics = ref(false);
const metricsData = ref<MetricsResponse | null>(null);

async function loadMetrics() {
    if (!props.selectedNode && !props.selectedEdge) {
        metricsData.value = null;
        return;
    }

    loadingMetrics.value = true;
    try {
        const params: Record<string, string | number> = { range: timeRange.value };
        if (props.selectedNode) {
            if (activeInterfaceId.value) {
                params.interface_id = activeInterfaceId.value;
            } else {
                params.device_id = props.selectedNode.device_id;
            }
        } else if (props.selectedEdge) {
            params.link_id = props.selectedEdge.link_id;
        }

        const { data } = await axios.get<MetricsResponse>('/api/topology/metrics', { params });
        metricsData.value = data;
        if (props.selectedNode && data.interface_id && !activeInterfaceId.value) {
            activeInterfaceId.value = data.interface_id;
        }
    } catch {
        metricsData.value = null;
    } finally {
        loadingMetrics.value = false;
    }
}

watch(
    () => [props.selectedNode?.device_id, props.selectedEdge?.link_id],
    () => {
        activeInterfaceId.value = null;
        loadMetrics();
    },
    { immediate: true }
);

watch(timeRange, () => {
    loadMetrics();
});

function selectInterfaceChart(ifId: number) {
    activeInterfaceId.value = ifId;
    loadMetrics();
}

// Compute SVG Dual-Series Area/Line paths (width 320, height 105)
const chartGeometry = computed(() => {
    const pts = metricsData.value?.points ?? [];
    if (pts.length < 2) {
        return null;
    }

    const W = 320;
    const H = 96;
    const maxBps = Math.max(
        1_000,
        ...pts.map((p) => Math.max(p.in_bps, p.out_bps))
    );

    const xOf = (idx: number) => (idx / (pts.length - 1)) * W;
    const yOf = (bps: number) => H - Math.min(H - 6, (bps / maxBps) * (H - 12)) - 2;

    const inCoords = pts.map((p, i) => `${xOf(i).toFixed(1)},${yOf(p.in_bps).toFixed(1)}`);
    const outCoords = pts.map((p, i) => `${xOf(i).toFixed(1)},${yOf(p.out_bps).toFixed(1)}`);

    const inLine = `M ${inCoords.join(' L ')}`;
    const inArea = `${inLine} L ${W},${H} L 0,${H} Z`;
    const outLine = `M ${outCoords.join(' L ')}`;

    return {
        inLine,
        inArea,
        outLine,
        firstLabel: pts[0]?.label ?? '',
        midLabel: pts[Math.floor(pts.length / 2)]?.label ?? '',
        lastLabel: pts[pts.length - 1]?.label ?? '',
    };
});

function formatBps(bps: number): string {
    if (bps >= 1_000_000_000) return `${(bps / 1_000_000_000).toFixed(2)} Gbps`;
    if (bps >= 1_000_000) return `${(bps / 1_000_000).toFixed(1)} Mbps`;
    if (bps >= 1_000) return `${(bps / 1_000).toFixed(1)} Kbps`;
    return `${bps} bps`;
}

function formatUptime(ticks: number | null): string {
    if (!ticks || ticks <= 0) return '—';
    const sec = Math.floor(ticks / 100);
    const d = Math.floor(sec / 86400);
    const h = Math.floor((sec % 86400) / 3600);
    return d > 0 ? `${d} วัน ${h} ชม.` : `${h} ชม.`;
}
</script>

<template>
    <div
        v-if="selectedNode || selectedCluster || selectedEdge"
        class="w-96 max-w-full bg-[#0E131F]/95 backdrop-blur border-l border-slate-800 flex flex-col h-full z-20 shadow-2xl"
    >
        <!-- Drawer Header -->
        <div class="px-4 py-3.5 border-b border-slate-800 flex items-center justify-between gap-2">
            <div class="flex items-center gap-2 min-w-0">
                <Server v-if="selectedNode" class="w-4 h-4 text-emerald-400 shrink-0" />
                <Layers v-else-if="selectedCluster" class="w-4 h-4 text-cyan-400 shrink-0" />
                <Cable v-else class="w-4 h-4 text-sky-400 shrink-0" />

                <h3 class="text-xs font-bold text-slate-100 truncate">
                    <template v-if="selectedNode">{{ selectedNode.name }}</template>
                    <template v-else-if="selectedCluster">{{ selectedCluster.label }}</template>
                    <template v-else-if="selectedEdge">
                        {{ selectedEdge.src_device_name }} ↔ {{ selectedEdge.dst_device_name }}
                    </template>
                </h3>
            </div>

            <button
                type="button"
                class="p-1 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800"
                @click="emit('close')"
            >
                <X class="w-4 h-4" />
            </button>
        </div>

        <!-- Drawer Body -->
        <div class="flex-1 overflow-y-auto p-4 space-y-4 text-xs">
            <!-- 1) Single Device Details -->
            <template v-if="selectedNode">
                <div class="grid grid-cols-2 gap-2.5 bg-[#111827] border border-slate-800 rounded-xl p-3">
                    <div>
                        <div class="text-[10px] text-slate-400">IP Address</div>
                        <div class="font-mono font-semibold text-slate-100 mt-0.5">
                            {{ selectedNode.ip_address || 'Unmanaged (LLDP)' }}
                        </div>
                    </div>
                    <div>
                        <div class="text-[10px] text-slate-400">สถานะ / Latency</div>
                        <div class="font-mono font-semibold mt-0.5" :class="selectedNode.status === 'down' ? 'text-rose-400' : 'text-emerald-400'">
                            {{ selectedNode.status.toUpperCase() }}
                            <span v-if="selectedNode.latency_ms !== null" class="text-slate-300">
                                · {{ selectedNode.latency_ms.toFixed(2) }} ms
                            </span>
                        </div>
                    </div>
                    <div>
                        <div class="text-[10px] text-slate-400">ยี่ห้อ / รุ่น</div>
                        <div class="text-slate-200 mt-0.5 truncate">
                            {{ selectedNode.vendor || '—' }} {{ selectedNode.model || '' }}
                        </div>
                    </div>
                    <div>
                        <div class="text-[10px] text-slate-400">Uptime</div>
                        <div class="font-mono text-slate-200 mt-0.5">
                            {{ formatUptime(selectedNode.sys_uptime_ticks) }}
                        </div>
                    </div>
                </div>
            </template>

            <!-- 2) Edge Summary Card -->
            <template v-else-if="selectedEdge">
                <div class="bg-[#111827] border border-slate-800 rounded-xl p-3.5 space-y-2.5">
                    <div class="flex items-center justify-between">
                        <span class="text-slate-400">โปรโตคอลค้นพบ</span>
                        <span class="font-mono font-bold uppercase text-slate-100">
                            {{ selectedEdge.discovery_protocol }}
                            <span
                                class="ml-1 text-[10px] px-1.5 py-0.5 rounded"
                                :class="
                                    selectedEdge.confidence === 'confirmed'
                                        ? 'bg-emerald-500/15 text-emerald-300'
                                        : 'bg-amber-500/15 text-amber-300'
                                "
                            >
                                {{ selectedEdge.confidence }}
                            </span>
                        </span>
                    </div>

                    <div class="flex items-center justify-between">
                        <span class="text-slate-400">พอร์ตต้นทาง</span>
                        <span class="font-mono text-sky-300">
                            {{ selectedEdge.src_device_name }} · {{ selectedEdge.src_port || '—' }}
                        </span>
                    </div>

                    <div class="flex items-center justify-between">
                        <span class="text-slate-400">พอร์ตปลายทาง</span>
                        <span class="font-mono text-emerald-300">
                            {{ selectedEdge.dst_device_name }} · {{ selectedEdge.dst_port || '—' }}
                        </span>
                    </div>

                    <div class="flex items-center justify-between">
                        <span class="text-slate-400">ความเร็วสาย</span>
                        <span class="font-mono font-semibold text-slate-100">
                            {{ selectedEdge.speed_mbps >= 1000 ? `${selectedEdge.speed_mbps / 1000} Gbps` : `${selectedEdge.speed_mbps} Mbps` }}
                            <span v-if="selectedEdge.is_lag" class="text-cyan-300">
                                (LAG {{ selectedEdge.lag_member_active }}/{{ selectedEdge.lag_member_total }})
                            </span>
                        </span>
                    </div>
                </div>
            </template>

            <!-- TimescaleDB Historical Traffic Chart (for both Node & Edge!) -->
            <div v-if="selectedNode || selectedEdge" class="bg-[#111827] border border-slate-800 rounded-xl p-3.5 space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-1.5 font-semibold text-slate-100">
                        <BarChart3 class="w-3.5 h-3.5 text-emerald-400" />
                        <span>กราฟ Traffic ย้อนหลัง</span>
                        <span v-if="metricsData?.if_name" class="font-mono text-[11px] text-emerald-400">
                            ({{ metricsData.if_name }})
                        </span>
                    </div>

                    <div class="inline-flex rounded-md bg-slate-950 p-0.5 border border-slate-800 text-[10px]">
                        <button
                            v-for="r in (['1h', '6h', '24h'] as const)"
                            :key="r"
                            type="button"
                            class="px-2 py-0.5 rounded font-mono transition"
                            :class="timeRange === r ? 'bg-slate-800 text-white font-semibold' : 'text-slate-400 hover:text-slate-200'"
                            @click="timeRange = r"
                        >
                            {{ r }}
                        </button>
                    </div>
                </div>

                <div v-if="loadingMetrics" class="h-28 flex items-center justify-center text-slate-400">
                    <Loader2 class="w-4 h-4 animate-spin mr-1.5 text-emerald-400" />
                    <span>กำลังดึงข้อมูล TimescaleDB...</span>
                </div>

                <template v-else-if="chartGeometry && metricsData">
                    <div class="bg-slate-950/90 border border-slate-800/80 rounded-lg p-2">
                        <svg viewBox="0 0 320 96" class="w-full h-24 overflow-visible">
                            <defs>
                                <linearGradient id="netraInGrad" x1="0" y1="0" x2="0" y2="1">
                                    <stop offset="0%" stop-color="#10B981" stop-opacity="0.38" />
                                    <stop offset="100%" stop-color="#10B981" stop-opacity="0.02" />
                                </linearGradient>
                            </defs>
                            <line x1="0" y1="24" x2="320" y2="24" stroke="#1E293B" stroke-dasharray="2 3" />
                            <line x1="0" y1="56" x2="320" y2="56" stroke="#1E293B" stroke-dasharray="2 3" />
                            <path :d="chartGeometry.inArea" fill="url(#netraInGrad)" />
                            <path :d="chartGeometry.outLine" fill="none" stroke="#38BDF8" stroke-width="1.5" />
                            <path :d="chartGeometry.inLine" fill="none" stroke="#10B981" stroke-width="2" />
                        </svg>
                        <div class="flex items-center justify-between text-[10px] font-mono text-slate-500 mt-1">
                            <span>{{ chartGeometry.firstLabel }}</span>
                            <span>{{ chartGeometry.midLabel }}</span>
                            <span>{{ chartGeometry.lastLabel }}</span>
                        </div>
                    </div>

                    <div class="grid grid-cols-3 gap-2 text-[10px] font-mono">
                        <div class="p-2 rounded-lg bg-slate-950 border border-slate-800/80">
                            <div class="text-slate-400 flex items-center gap-1">
                                <span class="w-2 h-2 rounded-full bg-emerald-400"></span> Peak In
                            </div>
                            <div class="text-slate-100 font-semibold mt-0.5">
                                {{ formatBps(metricsData.summary.peak_in_bps) }}
                            </div>
                        </div>
                        <div class="p-2 rounded-lg bg-slate-950 border border-slate-800/80">
                            <div class="text-slate-400 flex items-center gap-1">
                                <span class="w-2 h-2 rounded-full bg-sky-400"></span> Peak Out
                            </div>
                            <div class="text-slate-100 font-semibold mt-0.5">
                                {{ formatBps(metricsData.summary.peak_out_bps) }}
                            </div>
                        </div>
                        <div class="p-2 rounded-lg bg-slate-950 border border-slate-800/80">
                            <div class="text-slate-400">Max Util</div>
                            <div
                                class="font-semibold mt-0.5"
                                :class="metricsData.summary.max_util_pct >= 70 ? 'text-amber-400' : 'text-emerald-400'"
                            >
                                {{ metricsData.summary.max_util_pct }}%
                            </div>
                        </div>
                    </div>
                </template>

                <div v-else class="py-5 text-center text-[11px] text-slate-500">
                    ยังไม่มีประวัติ Time-Series สำหรับพอร์ตนี้ในกรอบเวลาที่เลือก
                </div>
            </div>

            <!-- Device Interfaces Selector List -->
            <div v-if="selectedNode" class="space-y-2">
                <div class="flex items-center justify-between">
                    <span class="font-semibold text-slate-200 flex items-center gap-1.5">
                        <Activity class="w-3.5 h-3.5 text-emerald-400" />
                        พอร์ตทั้งหมด ({{ selectedNode.interfaces.length }}) · คลิกเพื่อดูกราฟ
                    </span>
                </div>

                <div v-if="selectedNode.interfaces.length > 0" class="divide-y divide-slate-800 border border-slate-800 rounded-xl bg-[#111827] overflow-hidden">
                    <button
                        v-for="iface in selectedNode.interfaces"
                        :key="iface.id"
                        type="button"
                        class="w-full p-2.5 flex items-center justify-between gap-2 text-left transition"
                        :class="activeInterfaceId === iface.id ? 'bg-emerald-500/10' : 'hover:bg-slate-800/50'"
                        @click="selectInterfaceChart(iface.id)"
                    >
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5">
                                <span
                                    class="w-2 h-2 rounded-full shrink-0"
                                    :class="iface.oper_status === 1 ? 'bg-emerald-400' : 'bg-rose-500'"
                                ></span>
                                <span class="font-mono font-semibold text-slate-100">{{ iface.if_name }}</span>
                                <span
                                    v-if="iface.is_uplink"
                                    class="text-[9px] px-1.5 py-0.5 rounded bg-blue-500/15 text-blue-300 border border-blue-500/30"
                                >
                                    Uplink
                                </span>
                            </div>
                            <div class="text-[10px] text-slate-400 truncate mt-0.5">
                                {{ iface.if_alias || `${iface.speed_mbps >= 1000 ? `${iface.speed_mbps / 1000}G` : `${iface.speed_mbps}M`}` }}
                            </div>
                        </div>

                        <div class="text-right font-mono shrink-0">
                            <div :class="iface.util_pct >= 70 ? 'text-amber-400 font-bold' : 'text-emerald-400'">
                                {{ iface.util_pct }}%
                            </div>
                            <div class="text-[10px] text-slate-500">
                                {{ formatBps(iface.in_bps) }}
                            </div>
                        </div>
                    </button>
                </div>
            </div>

            <!-- 3) Cluster Group Details -->
            <template v-if="selectedCluster">
                <div class="p-3 rounded-xl bg-[#111827] border border-slate-800 flex items-center justify-between">
                    <div>
                        <div class="text-[11px] text-slate-400">เชื่อมต่อกับสวิตช์</div>
                        <div class="font-semibold text-slate-100 mt-0.5">{{ selectedCluster.parent_device_name }}</div>
                    </div>
                    <button
                        type="button"
                        class="px-3 py-1.5 rounded-lg bg-cyan-500/15 hover:bg-cyan-500/25 border border-cyan-500/40 text-cyan-300 font-semibold text-[11px]"
                        @click="emit('expand-cluster', selectedCluster.cluster_id)"
                    >
                        ขยายแสดงแยกทุกตัว
                    </button>
                </div>

                <div class="divide-y divide-slate-800 border border-slate-800 rounded-xl bg-[#111827] overflow-hidden">
                    <div
                        v-for="member in selectedCluster.members"
                        :key="member.device_id"
                        class="p-3 flex items-center justify-between gap-2"
                    >
                        <div class="min-w-0">
                            <div class="font-semibold text-slate-100 truncate">{{ member.name }}</div>
                            <div class="font-mono text-[11px] text-slate-400">{{ member.ip_address || '—' }}</div>
                        </div>
                        <span
                            class="px-2 py-0.5 rounded-full text-[10px] font-mono border"
                            :class="
                                member.status === 'up'
                                    ? 'bg-emerald-500/10 text-emerald-300 border-emerald-500/30'
                                    : member.status === 'warning'
                                      ? 'bg-amber-500/10 text-amber-300 border-amber-500/30'
                                      : 'bg-rose-500/10 text-rose-300 border-rose-500/30'
                            "
                        >
                            {{ member.status }}
                        </span>
                    </div>
                </div>
            </template>
        </div>
    </div>
</template>
