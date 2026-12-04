<script setup lang="ts">
import type { GroupClusterNodeData, TopologyEdgePayload, TopologyNodePayload } from '@/types/topology';
import { Activity, Cable, Layers, Server, X } from 'lucide-vue-next';

defineProps<{
    selectedNode: TopologyNodePayload | null;
    selectedCluster: GroupClusterNodeData | null;
    selectedEdge: TopologyEdgePayload | null;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'expand-cluster', clusterId: string): void;
}>();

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
                    <div v-if="selectedNode.mac_address" class="col-span-2">
                        <div class="text-[10px] text-slate-400">MAC Address</div>
                        <div class="font-mono text-slate-300 mt-0.5">{{ selectedNode.mac_address }}</div>
                    </div>
                </div>

                <div v-if="selectedNode.sys_descr" class="p-3 rounded-xl bg-slate-950 border border-slate-800/80 text-[11px] font-mono text-slate-400 break-words">
                    {{ selectedNode.sys_descr }}
                </div>

                <!-- Device Interfaces List -->
                <div class="space-y-2">
                    <div class="flex items-center justify-between">
                        <span class="font-semibold text-slate-200 flex items-center gap-1.5">
                            <Activity class="w-3.5 h-3.5 text-emerald-400" />
                            พอร์ตเชื่อมต่อ ({{ selectedNode.interfaces.length }})
                        </span>
                    </div>

                    <div v-if="selectedNode.interfaces.length > 0" class="divide-y divide-slate-800 border border-slate-800 rounded-xl bg-[#111827] overflow-hidden">
                        <div
                            v-for="iface in selectedNode.interfaces"
                            :key="iface.id"
                            class="p-2.5 flex items-center justify-between gap-2"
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
                        </div>
                    </div>
                    <div v-else class="p-4 rounded-xl bg-[#111827] border border-slate-800 text-center text-slate-500 text-[11px]">
                        ไม่มีข้อมูลพอร์ต SNMP สำหรับอุปกรณ์นี้
                    </div>
                </div>
            </template>

            <!-- 2) Cluster Group Details -->
            <template v-else-if="selectedCluster">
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

            <!-- 3) Link / Edge Details -->
            <template v-else-if="selectedEdge">
                <div class="bg-[#111827] border border-slate-800 rounded-xl p-3.5 space-y-3">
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

                    <div class="pt-2 border-t border-slate-800 space-y-1.5">
                        <div class="flex items-center justify-between font-mono">
                            <span class="text-slate-400">Utilization</span>
                            <span class="font-bold" :class="selectedEdge.util_pct >= 70 ? 'text-amber-400' : 'text-emerald-400'">
                                {{ selectedEdge.util_pct }}%
                            </span>
                        </div>
                        <div class="w-full h-2 bg-slate-800 rounded-full overflow-hidden">
                            <div
                                class="h-full rounded-full"
                                :class="selectedEdge.status === 'down' ? 'bg-rose-500' : selectedEdge.util_pct >= 70 ? 'bg-amber-400' : 'bg-emerald-500'"
                                :style="{ width: `${Math.min(100, Math.max(4, selectedEdge.util_pct))}%` }"
                            ></div>
                        </div>
                        <div class="flex items-center justify-between text-[11px] font-mono text-slate-400 pt-1">
                            <span>In: {{ formatBps(selectedEdge.in_bps) }}</span>
                            <span>Out: {{ formatBps(selectedEdge.out_bps) }}</span>
                        </div>
                    </div>
                </div>
            </template>
        </div>
    </div>
</template>
