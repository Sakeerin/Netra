<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Activity, Lock, Mail, ShieldCheck } from 'lucide-vue-next';

const form = useForm({
    email: 'admin@netra.local',
    password: 'password',
    remember: true,
});

function submit() {
    form.post('/login', {
        onFinish: () => form.reset('password'),
    });
}
</script>

<template>
    <Head title="เข้าสู่ระบบ NOC" />

    <div class="min-h-screen noc-dot-grid flex items-center justify-center p-4">
        <div class="w-full max-w-md bg-[#111827]/95 backdrop-blur border border-slate-800 rounded-2xl shadow-2xl p-8 space-y-6">
            <div class="flex flex-col items-center text-center space-y-2">
                <div class="w-12 h-12 rounded-xl bg-emerald-500/15 border border-emerald-500/40 flex items-center justify-center text-emerald-400">
                    <Activity class="w-7 h-7" />
                </div>
                <h1 class="text-xl font-bold tracking-wide text-slate-100">
                    NETRA NOC PLATFORM
                </h1>
                <p class="text-xs text-slate-400">
                    Automated Network Topology &amp; Live IT Monitoring System
                </p>
            </div>

            <form class="space-y-4" @submit.prevent="submit">
                <div>
                    <label class="block text-xs font-medium text-slate-300 mb-1.5">อีเมลผู้ดูแลระบบ</label>
                    <div class="relative">
                        <Mail class="w-4 h-4 text-slate-500 absolute left-3 top-1/2 -translate-y-1/2" />
                        <input
                            v-model="form.email"
                            type="email"
                            required
                            autofocus
                            class="w-full pl-9 pr-3 py-2.5 rounded-lg bg-slate-950 border border-slate-800 text-sm text-slate-100 focus:outline-none focus:border-emerald-500"
                            placeholder="admin@netra.local"
                        />
                    </div>
                    <p v-if="form.errors.email" class="mt-1 text-xs text-rose-400">
                        {{ form.errors.email }}
                    </p>
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-300 mb-1.5">รหัสผ่าน</label>
                    <div class="relative">
                        <Lock class="w-4 h-4 text-slate-500 absolute left-3 top-1/2 -translate-y-1/2" />
                        <input
                            v-model="form.password"
                            type="password"
                            required
                            class="w-full pl-9 pr-3 py-2.5 rounded-lg bg-slate-950 border border-slate-800 text-sm text-slate-100 focus:outline-none focus:border-emerald-500"
                            placeholder="••••••••"
                        />
                    </div>
                </div>

                <div class="flex items-center justify-between text-xs">
                    <label class="inline-flex items-center gap-2 text-slate-400 cursor-pointer">
                        <input
                            v-model="form.remember"
                            type="checkbox"
                            class="rounded bg-slate-900 border-slate-700 text-emerald-500 focus:ring-0"
                        />
                        <span>จดจำการเข้าสู่ระบบ</span>
                    </label>
                    <span class="text-slate-500 font-mono">SNMP v2c/v3 · ICMP</span>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="w-full py-2.5 px-4 rounded-lg bg-emerald-600 hover:bg-emerald-500 disabled:opacity-50 text-white font-semibold text-sm transition flex items-center justify-center gap-2 shadow-lg shadow-emerald-600/20"
                >
                    <ShieldCheck class="w-4 h-4" />
                    <span>{{ form.processing ? 'กำลังตรวจสอบสิทธิ์...' : 'เข้าสู่ระบบ Netra NOC' }}</span>
                </button>
            </form>
        </div>
    </div>
</template>
