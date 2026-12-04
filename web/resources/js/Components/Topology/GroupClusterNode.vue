<script setup lang="ts">
import { Handle, Position } from '@vue-flow/core';
import type { GroupClusterNodeData } from '@/types/topology';
import { Layers, Phone, Wifi } from 'lucide-vue-next';

defineProps<{
    id: string;
    data: GroupClusterNodeData;
    selected?: boolean;
}>();

const emit = defineEmits<{
    (e: 'expand-cluster', clusterId: string): void;
}>();
</script>

<template>
    <div
        class="relative w-[228px] rounded-xl border border-cyan-500/40 bg-[#111827] shadow-lg transition-all select-none overflow-hidden"
        :class="selected || data.highlighted ? 'ring-2 ring-cyan-400' : 'hover:border-cyan-400/70'"
    >
        <div
            class="absolute inset-y-0 left-0 w-1.5"
            :class="data.down_count > 0 ? 'bg-rose-500' : data.warn_count > 0 ? 'bg-amber-400' : 'bg-cyan-400'"
        ></div>

        <div class="pl-4 pr-3 py-2.5 space-y-1.5">
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-2 min-w-0">
                    <div class="w-7 h-7 rounded-lg bg-cyan-500/15 border border-cyan-500/30 flex items-center justify-center text-cyan-300 shrink-0">
                        <Wifi v-if="data.group_type === 'ap'" class="w-4 h-4" />
                        <Phone v-else class="w-4 h-4" />
                    </div>
                    <div class="min-w-0">
                        <div class="text-xs font-bold text-slate-100 truncate">
                            {{ data.label }}
                        </div>
                        <div class="text-[10px] text-slate-400 truncate">
                            บน {{ data.parent_device_name }}
                        </div>
                    </div>
                </div>

                <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-cyan-500/20 text-cyan-300 border border-cyan-500/30 shrink-0">
                    ×{{ data.members.length }}
                </span>
            </div>

            <div class="flex items-center justify-between text-[10px] pt-0.5 border-t border-slate-800/90">
                <div class="flex items-center gap-2 font-mono">
                    <span class="text-emerald-400">{{ data.up_count }} up</span>
                    <span v-if="data.warn_count > 0" class="text-amber-400">{{ data.warn_count }} warn</span>
                    <span v-if="data.down_count > 0" class="text-rose-400">{{ data.down_count }} down</span>
                </div>

                <button
                    type="button"
                    class="inline-flex items-center gap-1 text-cyan-300 hover:text-cyan-200 font-medium"
                    @click.stop="emit('expand-cluster', data.cluster_id)"
                >
                    <Layers class="w-3 h-3" />
                    <span>แยกกลุ่ม</span>
                </button>
            </div>
        </div>

        <Handle id="top" type="target" :position="Position.Top" class="!opacity-0 !w-2 !h-2" />
        <Handle id="bottom" type="source" :position="Position.Bottom" class="!opacity-0 !w-2 !h-2" />
    </div>
</template>
