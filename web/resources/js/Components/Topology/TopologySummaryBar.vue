<script setup lang="ts">
import type { TopologySummary } from '@/types/topology';
import { Network } from 'lucide-vue-next';

defineProps<{
    summary: TopologySummary;
    showUnplacedTray: boolean;
    wsConnected?: boolean;
}>();

const emit = defineEmits<{
    (e: 'toggle-unplaced'): void;
    (e: 'switch-audit-filter', status: string): void;
}>();
</script>

<template>
    <div class="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2 bg-[#0E131F]/95 border-b border-slate-800/90 text-[11px]">
        <div class="flex flex-wrap items-center gap-1.5">
            <!-- Total Devices -->
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-slate-900 border border-slate-800 text-slate-300">
                <Network class="w-3.5 h-3.5 text-slate-400" />
                <span>อุปกรณ์</span>
                <strong class="text-white font-semibold">{{ summary.total_devices }}</strong>
            </span>

            <!-- Total Links & Uplinks -->
            <button
                type="button"
                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md bg-slate-900 hover:bg-slate-800 border border-slate-800 text-slate-300 transition"
                @click="emit('switch-audit-filter', 'all')"
            >
                <span>ลิงก์</span>
                <strong class="text-white font-semibold">{{ summary.total_links }}</strong>
                <span class="text-slate-400">(uplink {{ summary.uplink_links }})</span>
            </button>

            <!-- Down Links -->
            <button
                type="button"
                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md border transition"
                :class="
                    summary.down_links > 0
                        ? 'bg-rose-500/15 border-rose-500/40 text-rose-300 hover:bg-rose-500/25'
                        : 'bg-slate-900 border-slate-800 text-slate-400'
                "
                @click="emit('switch-audit-filter', 'down')"
            >
                <span>สายหลุด</span>
                <strong :class="summary.down_links > 0 ? 'text-rose-300' : 'text-slate-200'">
                    {{ summary.down_links }}
                </strong>
            </button>

            <!-- Problem Links (High Util / Partial LAG / Stale) -->
            <button
                type="button"
                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md border transition"
                :class="
                    summary.problem_links > 0
                        ? 'bg-amber-500/15 border-amber-500/40 text-amber-300 hover:bg-amber-500/25'
                        : 'bg-slate-900 border-slate-800 text-slate-400'
                "
                @click="emit('switch-audit-filter', 'problem')"
            >
                <span>ลิงก์มีปัญหา</span>
                <strong :class="summary.problem_links > 0 ? 'text-amber-300' : 'text-slate-200'">
                    {{ summary.problem_links }}
                </strong>
            </button>

            <!-- Down / Critical Devices -->
            <span
                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md border"
                :class="
                    summary.down_devices > 0
                        ? 'bg-rose-500/15 border-rose-500/40 text-rose-300'
                        : 'bg-slate-900 border-slate-800 text-slate-400'
                "
            >
                <span>อุปกรณ์ดับ/วิกฤต</span>
                <strong :class="summary.down_devices > 0 ? 'text-rose-300' : 'text-slate-200'">
                    {{ summary.down_devices }}
                </strong>
            </span>

            <!-- Unplaced Devices -->
            <button
                type="button"
                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md border transition"
                :class="
                    showUnplacedTray
                        ? 'bg-amber-500/20 border-amber-500/50 text-amber-200'
                        : 'bg-slate-900 hover:bg-slate-800 border-slate-800 text-slate-300'
                "
                @click="emit('toggle-unplaced')"
            >
                <span>ยังไม่ทราบตำแหน่ง</span>
                <strong class="text-white">{{ summary.unplaced_devices }}</strong>
            </button>

            <!-- Estimated MAC+ARP Placement -->
            <button
                v-if="summary.estimated_devices > 0"
                type="button"
                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md bg-amber-500/15 hover:bg-amber-500/25 border border-amber-500/40 text-amber-300 transition"
                @click="emit('switch-audit-filter', 'estimated')"
            >
                <span>ตำแหน่งโดยประมาณ</span>
                <strong class="font-bold">{{ summary.estimated_devices }}</strong>
            </button>
        </div>

        <div class="flex items-center gap-2.5 text-[11px] text-slate-400 font-mono shrink-0">
            <span
                class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded border text-[10px]"
                :class="
                    wsConnected
                        ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-300'
                        : 'bg-slate-900 border-slate-800 text-slate-400'
                "
            >
                <span
                    class="w-1.5 h-1.5 rounded-full"
                    :class="wsConnected ? 'bg-emerald-400 animate-pulse' : 'bg-slate-500'"
                ></span>
                {{ wsConnected ? 'Reverb Live' : 'Auto-Poll 60s' }}
            </span>
            <span>อัปเดต {{ summary.last_updated_at }}</span>
        </div>
    </div>
</template>
