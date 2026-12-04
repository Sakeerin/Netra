<script setup lang="ts">
import { computed } from 'vue';
import { EdgeLabelRenderer, getStraightPath, type Position } from '@vue-flow/core';
import type { TopologyEdgeData } from '@/types/topology';

const props = defineProps<{
    id: string;
    sourceX: number;
    sourceY: number;
    targetX: number;
    targetY: number;
    sourcePosition: Position;
    targetPosition: Position;
    data: TopologyEdgeData;
    selected?: boolean;
}>();

const straightPath = computed(() => {
    const [path, labelX, labelY] = getStraightPath({
        sourceX: props.sourceX,
        sourceY: props.sourceY,
        targetX: props.targetX,
        targetY: props.targetY,
    });
    return { path, labelX, labelY };
});

const strokeWidth = computed(() => {
    const spd = props.data?.speed_mbps ?? 0;
    if (spd >= 20000) return 4.5;
    if (spd >= 10000) return 3.5;
    if (spd >= 2000) return 2.5;
    return 1.75;
});

const edgeStyle = computed(() => {
    const d = props.data;
    if (!d) {
        return { color: '#10B981', dasharray: undefined };
    }

    if (d.status === 'down') {
        return { color: '#EF4444', dasharray: '5 4' };
    }
    if (d.status === 'stale') {
        return { color: '#64748B', dasharray: '2 4' };
    }
    if (d.status === 'lag_partial') {
        return { color: '#F97316', dasharray: '10 4 3 4' };
    }
    if (d.status === 'high_util') {
        return { color: '#F59E0B', dasharray: d.confidence === 'estimated' ? '6 4' : undefined };
    }
    if (d.confidence === 'estimated') {
        return { color: '#34D399', dasharray: '4 4' };
    }

    return { color: '#10B981', dasharray: undefined };
});

// Phase 3 Multi-particle speed & density scaled by real-time bandwidth utilization
const flowConfig = computed(() => {
    const d = props.data;
    if (!d || !d.showTrafficFlow || d.status === 'down' || d.status === 'stale') {
        return { enabled: false, duration: 2.8, offsets: [] as string[], color: '#6EE7B7' };
    }

    const util = d.util_pct ?? 0;
    if (util >= 70) {
        return {
            enabled: true,
            duration: 0.95,
            offsets: ['0s', '0.32s', '0.64s'],
            color: '#FDE68A',
        };
    }
    if (util >= 18) {
        return {
            enabled: true,
            duration: 1.65,
            offsets: ['0s', '0.82s'],
            color: '#6EE7B7',
        };
    }

    return {
        enabled: true,
        duration: 2.7,
        offsets: ['0s'],
        color: '#6EE7B7',
    };
});

const speedAndUtilLabel = computed(() => {
    const d = props.data;
    if (!d) return '';
    if (d.isClusterLink && d.clusterCount) {
        return `×${d.clusterCount} links`;
    }

    const spd = d.speed_mbps >= 1000 ? `${Math.round(d.speed_mbps / 1000)}G` : d.speed_mbps > 0 ? `${d.speed_mbps}M` : '';
    const lagTag = d.is_lag && d.lag_member_total > 1 ? ` · ×${d.lag_member_total}` : '';
    const utilTag = d.status === 'down' ? ' · DOWN' : ` · ${Math.round(d.util_pct)}%`;

    return `${spd}${lagTag}${utilTag}`.trim();
});

const srcPortCoords = computed(() => ({
    x: props.sourceX + (props.targetX - props.sourceX) * 0.24,
    y: props.sourceY + (props.targetY - props.sourceY) * 0.24,
}));

const dstPortCoords = computed(() => ({
    x: props.sourceX + (props.targetX - props.sourceX) * 0.76,
    y: props.sourceY + (props.targetY - props.sourceY) * 0.76,
}));
</script>

<template>
    <g class="vue-flow__edge-netra group cursor-pointer">
        <path :d="straightPath.path" fill="none" stroke="transparent" stroke-width="16" />

        <path
            v-if="selected || data?.status === 'high_util'"
            :d="straightPath.path"
            fill="none"
            :stroke="edgeStyle.color"
            :stroke-width="strokeWidth + 4"
            :stroke-opacity="selected ? 0.3 : 0.16"
        />

        <path
            :id="`edge-path-${id}`"
            :d="straightPath.path"
            fill="none"
            :stroke="edgeStyle.color"
            :stroke-width="strokeWidth"
            :stroke-dasharray="edgeStyle.dasharray"
            stroke-linecap="round"
            class="transition-colors duration-200"
        />

        <!-- Staggered Animated Traffic Flow Particles -->
        <template v-if="flowConfig.enabled">
            <circle
                v-for="(beginOffset, idx) in flowConfig.offsets"
                :key="idx"
                :r="strokeWidth >= 3.5 ? 3.3 : 2.5"
                :fill="flowConfig.color"
            >
                <animateMotion
                    :dur="`${flowConfig.duration}s`"
                    :begin="beginOffset"
                    repeatCount="indefinite"
                    :path="straightPath.path"
                />
            </circle>
        </template>
    </g>

    <EdgeLabelRenderer>
        <div
            v-if="data?.showPortLabels && data.src_port"
            :style="{
                position: 'absolute',
                transform: `translate(-50%, -50%) translate(${srcPortCoords.x}px, ${srcPortCoords.y}px)`,
                pointerEvents: 'none',
            }"
            class="px-1.5 py-0.5 rounded bg-[#0B0F17]/90 border border-slate-800/90 text-[10px] font-mono text-sky-300 whitespace-nowrap"
        >
            {{ data.src_port }}
        </div>

        <div
            v-if="data?.showPortLabels && speedAndUtilLabel"
            :style="{
                position: 'absolute',
                transform: `translate(-50%, -50%) translate(${straightPath.labelX}px, ${straightPath.labelY}px)`,
                pointerEvents: 'none',
            }"
            class="px-1.5 py-0.5 rounded bg-[#0B0F17]/95 text-[10px] font-mono font-semibold whitespace-nowrap"
            :class="{
                'text-rose-400 border border-rose-500/40': data.status === 'down',
                'text-amber-300 border border-amber-500/40': data.status === 'high_util' || data.status === 'lag_partial',
                'text-emerald-400': data.status === 'up',
                'text-slate-400': data.status === 'stale',
            }"
        >
            {{ speedAndUtilLabel }}
        </div>

        <div
            v-if="data?.showPortLabels && data.dst_port"
            :style="{
                position: 'absolute',
                transform: `translate(-50%, -50%) translate(${dstPortCoords.x}px, ${dstPortCoords.y}px)`,
                pointerEvents: 'none',
            }"
            class="px-1.5 py-0.5 rounded bg-[#0B0F17]/90 border border-slate-800/90 text-[10px] font-mono text-slate-300 whitespace-nowrap"
        >
            {{ data.dst_port }}
        </div>
    </EdgeLabelRenderer>
</template>
