<script setup lang="ts">
import { computed } from 'vue';
import { Handle, Position } from '@vue-flow/core';
import type { TopologyNodeData } from '@/types/topology';
import {
    Cpu,
    HardDrive,
    Monitor,
    Network,
    Phone,
    Router,
    Server,
    Shield,
    Wifi,
} from 'lucide-vue-next';

const props = defineProps<{
    id: string;
    data: TopologyNodeData;
    selected?: boolean;
}>();

const iconComponent = computed(() => {
    switch (props.data.device_type) {
        case 'switch':
            return Network;
        case 'firewall':
            return Shield;
        case 'router':
            return Router;
        case 'ap':
            return Wifi;
        case 'nas':
            return HardDrive;
        case 'hypervisor':
            return Monitor;
        case 'idrac':
            return Cpu;
        case 'ip_phone':
            return Phone;
        default:
            return Server;
    }
});

const accentClasses = computed(() => {
    if (!props.data.is_managed) {
        return {
            card: 'border-dashed border-slate-600 bg-[#111827]/90',
            bar: 'bg-slate-500',
            icon: 'text-slate-300 bg-slate-800/80 border-slate-700',
        };
    }

    switch (props.data.status) {
        case 'down':
        case 'critical':
            return {
                card: 'border-rose-500/80 bg-[#161118] shadow-rose-500/15',
                bar: 'bg-rose-500',
                icon: 'text-rose-400 bg-rose-500/10 border-rose-500/30',
            };
        case 'warning':
            return {
                card: 'border-amber-500/70 bg-[#111827] shadow-amber-500/10',
                bar: 'bg-amber-400',
                icon: 'text-amber-400 bg-amber-500/10 border-amber-500/30',
            };
        default:
            return {
                card: 'border-slate-800 hover:border-emerald-500/50 bg-[#111827]',
                bar: 'bg-emerald-500',
                icon: 'text-slate-200 bg-slate-800/90 border-slate-700',
            };
    }
});

const subtitleText = computed(() => {
    const parts: string[] = [];
    if (props.data.ip_address) {
        parts.push(props.data.ip_address);
    } else if (!props.data.is_managed) {
        parts.push('นอกระบบ (LLDP)');
    }
    if (props.data.is_estimated) {
        parts.push('ตำแหน่งโดยประมาณ');
    } else if (props.data.model) {
        parts.push(props.data.model);
    }
    return parts.join(' · ') || props.data.device_type;
});
</script>

<template>
    <div
        class="relative w-[220px] rounded-xl border shadow-lg transition-all duration-150 select-none overflow-hidden"
        :class="[
            accentClasses.card,
            selected || data.highlighted ? 'ring-2 ring-blue-500 border-blue-400 shadow-blue-500/25' : '',
        ]"
    >
        <!-- Left NOC Status Accent Bar (matches reference screenshot) -->
        <div class="absolute inset-y-0 left-0 w-1.5" :class="accentClasses.bar"></div>

        <div class="pl-4 pr-3 py-2.5 flex items-center gap-2.5">
            <div
                class="w-8 h-8 rounded-lg border flex items-center justify-center shrink-0"
                :class="accentClasses.icon"
            >
                <component :is="iconComponent" class="w-4 h-4" />
            </div>

            <div class="min-w-0 flex-1 leading-snug">
                <div class="flex items-center justify-between gap-1">
                    <span class="text-xs font-bold text-slate-100 truncate" :title="data.name">
                        {{ data.name }}
                    </span>
                    <span
                        v-if="data.status === 'down' || data.status === 'critical'"
                        class="w-2 h-2 rounded-full bg-rose-500 animate-ping shrink-0"
                    ></span>
                </div>

                <div
                    class="text-[11px] truncate font-mono"
                    :class="data.is_estimated ? 'text-amber-300/90' : 'text-slate-400'"
                    :title="subtitleText"
                >
                    {{ subtitleText }}
                </div>
            </div>
        </div>

        <!-- Hidden connection handles on all 4 sides for clean Vue Flow routing -->
        <Handle id="top" type="target" :position="Position.Top" class="!opacity-0 !w-2 !h-2" />
        <Handle id="bottom" type="source" :position="Position.Bottom" class="!opacity-0 !w-2 !h-2" />
    </div>
</template>
