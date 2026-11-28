<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Layers, Server } from 'lucide-vue-next';

defineProps<{
    title: string;
    phase: string;
    description: string;
    stats: {
        devices: number;
        links: number;
    };
}>();
</script>

<template>
    <Head :title="title" />

    <AppLayout :title="title">
        <div class="noc-dot-grid border border-slate-800 rounded-2xl p-10 flex flex-col items-center justify-center text-center min-h-[420px] space-y-4">
            <div class="w-14 h-14 rounded-2xl bg-blue-500/15 border border-blue-500/30 flex items-center justify-center text-blue-400">
                <Layers class="w-7 h-7" />
            </div>
            <span class="px-3 py-1 rounded-full text-xs font-mono font-semibold bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">
                Roadmap · {{ phase }}
            </span>
            <h2 class="text-lg font-bold text-slate-100">{{ title }}</h2>
            <p class="text-sm text-slate-400 max-w-xl leading-relaxed">
                {{ description }}
            </p>
            <div class="flex items-center gap-4 text-xs text-slate-300 font-mono pt-2">
                <span>ฐานข้อมูลพร้อมใช้งาน: {{ stats.devices }} รายการ</span>
                <span>·</span>
                <span>Links: {{ stats.links }} รายการ</span>
            </div>
            <Link
                href="/devices"
                class="mt-2 inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-xs font-semibold text-slate-100 transition"
            >
                <Server class="w-4 h-4 text-emerald-400" />
                <span>ไปที่หน้าจัดการอุปกรณ์ (Phase 1 Inventory)</span>
            </Link>
        </div>
    </AppLayout>
</template>
