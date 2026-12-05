<script setup lang="ts">
import { computed } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import type { SharedPageProps } from '@/types/topology';
import {
    Activity,
    Bell,
    Cable,
    FileSpreadsheet,
    Gauge,
    LayoutDashboard,
    LogOut,
    Network,
    Plus,
    RefreshCw,
    Server,
    Settings,
    ShieldCheck,
} from 'lucide-vue-next';

const props = withDefaults(
    defineProps<{
        title: string;
        showAddDeviceButton?: boolean;
    }>(),
    {
        showAddDeviceButton: true,
    }
);

const emit = defineEmits<{
    (e: 'open-add-device'): void;
}>();

const page = usePage<SharedPageProps>();
const user = computed(() => page.props.auth?.user);
const navCounts = computed(() => page.props.navCounts ?? { openAlerts: 0, totalDevices: 0, downDevices: 0 });
const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.flash?.error);

const currentUrl = computed(() => page.url);

const navItems = computed(() => [
    {
        label: 'Dashboard ภาพรวม',
        href: '/dashboard',
        icon: LayoutDashboard,
        active: currentUrl.value.startsWith('/dashboard'),
        badge: null as number | null,
        badgeClass: '',
    },
    {
        label: 'การแจ้งเตือน',
        href: '/alerts',
        icon: Bell,
        active: currentUrl.value.startsWith('/alerts'),
        badge: navCounts.value.openAlerts > 0 ? navCounts.value.openAlerts : null,
        badgeClass: 'bg-amber-500 text-slate-950',
    },
    {
        label: 'รายงานสุขภาพรายสัปดาห์',
        href: '/reports/weekly',
        icon: FileSpreadsheet,
        active: currentUrl.value.startsWith('/reports/weekly'),
        badge: null,
        badgeClass: '',
    },
    {
        label: 'Capacity & Headroom',
        href: '/capacity',
        icon: Gauge,
        active: currentUrl.value.startsWith('/capacity'),
        badge: null,
        badgeClass: '',
    },
    {
        label: 'เครือข่าย: พอร์ต / MAC',
        href: '/network/port-mac',
        icon: Cable,
        active: currentUrl.value.startsWith('/network/port-mac'),
        badge: null,
        badgeClass: '',
    },
    {
        label: 'Network Diagram',
        href: '/topology',
        icon: Network,
        active: currentUrl.value.startsWith('/topology'),
        badge: null,
        badgeClass: '',
    },
    {
        label: 'อุปกรณ์เครือข่าย',
        href: '/devices',
        icon: Server,
        active: currentUrl.value.startsWith('/devices'),
        badge: navCounts.value.totalDevices > 0 ? navCounts.value.totalDevices : null,
        badgeClass: navCounts.value.downDevices > 0 ? 'bg-rose-500/20 text-rose-300 border border-rose-500/40' : 'bg-slate-800 text-slate-300',
    },
    {
        label: 'แอปพลิเคชัน / SSL / Sensors',
        href: '/probes',
        icon: ShieldCheck,
        active: currentUrl.value.startsWith('/probes'),
        badge: (navCounts.value.probeIssues ?? 0) > 0 ? (navCounts.value.probeIssues ?? 0) : null,
        badgeClass: 'bg-amber-500/20 text-amber-300 border border-amber-500/40',
    },
    {
        label: 'ช่องทางแจ้งเตือน (LINE)',
        href: '/settings/notifications',
        icon: Settings,
        active: currentUrl.value.startsWith('/settings'),
        badge: null,
        badgeClass: '',
    },
]);

function refreshPage() {
    router.reload();
}

function handleAddDeviceClick() {
    if (currentUrl.value.startsWith('/devices')) {
        emit('open-add-device');
    } else {
        router.visit('/devices?create=1');
    }
}

function logout() {
    router.post('/logout');
}
</script>

<template>
    <div class="min-h-screen flex bg-[#0B0F17] text-slate-100">
        <!-- NOC Left Sidebar -->
        <aside class="w-64 shrink-0 bg-[#0E131F] border-r border-slate-800/90 flex flex-col justify-between select-none">
            <div>
                <!-- Brand Header -->
                <div class="h-14 px-4 flex items-center gap-3 border-b border-slate-800/80">
                    <div class="w-8 h-8 rounded-lg bg-emerald-500/15 border border-emerald-500/40 flex items-center justify-center text-emerald-400 shadow-sm shadow-emerald-500/10">
                        <Activity class="w-5 h-5" />
                    </div>
                    <div class="leading-tight">
                        <div class="font-bold tracking-wide text-slate-100 text-base flex items-center gap-1.5">
                            NETRA
                            <span class="text-[10px] font-mono uppercase px-1.5 py-0.5 rounded bg-emerald-500/15 text-emerald-400 border border-emerald-500/30">
                                NOC
                            </span>
                        </div>
                        <div class="text-[11px] text-slate-400 truncate">
                            Auto-Topology &amp; Live Monitor
                        </div>
                    </div>
                </div>

                <!-- Navigation Menu -->
                <nav class="p-2.5 space-y-1">
                    <Link
                        v-for="item in navItems"
                        :key="item.href"
                        :href="item.href"
                        class="flex items-center justify-between px-3 py-2.5 rounded-lg text-xs font-medium transition-colors"
                        :class="
                            item.active
                                ? 'bg-blue-500/15 text-blue-300 border border-blue-500/30 shadow-sm'
                                : 'text-slate-400 hover:text-slate-100 hover:bg-slate-800/60 border border-transparent'
                        "
                    >
                        <div class="flex items-center gap-2.5 truncate">
                            <component
                                :is="item.icon"
                                class="w-4 h-4 shrink-0"
                                :class="item.active ? 'text-blue-400' : 'text-slate-400'"
                            />
                            <span class="truncate">{{ item.label }}</span>
                        </div>
                        <span
                            v-if="item.badge !== null"
                            class="ml-2 px-1.5 py-0.5 text-[10px] font-semibold rounded-full leading-none"
                            :class="item.badgeClass"
                        >
                            {{ item.badge }}
                        </span>
                    </Link>
                </nav>
            </div>

            <!-- Poller Engine Status Footer -->
            <div class="p-3 border-t border-slate-800/80 space-y-2.5">
                <div class="px-3 py-2 rounded-lg bg-slate-900/90 border border-slate-800 text-[11px] space-y-1">
                    <div class="flex items-center justify-between">
                        <span class="text-slate-400">SNMP / ICMP Poller</span>
                        <span class="inline-flex items-center gap-1 text-emerald-400 font-medium">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                            Active
                        </span>
                    </div>
                    <div class="text-slate-500 font-mono text-[10px]">
                        Fast: {{ page.props.pollIntervalSec || 60 }}s · Slow: 5m
                    </div>
                </div>
            </div>
        </aside>

        <!-- Main Content Area -->
        <div class="flex-1 flex flex-col min-w-0">
            <!-- Top NOC Bar -->
            <header class="h-14 px-6 bg-[#0E131F]/90 backdrop-blur border-b border-slate-800/90 flex items-center justify-between gap-4 sticky top-0 z-20">
                <div class="flex items-center gap-3 min-w-0">
                    <h1 class="text-base font-semibold text-slate-100 truncate">
                        {{ props.title }}
                    </h1>
                </div>

                <div class="flex items-center gap-2.5">
                    <div class="hidden sm:flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-slate-900 border border-slate-800 text-xs text-slate-300">
                        <RefreshCw class="w-3.5 h-3.5 text-emerald-400" />
                        <span>ทุก 1 นาที</span>
                    </div>

                    <button
                        type="button"
                        title="รีเฟรชข้อมูล"
                        class="p-2 rounded-lg bg-slate-900 hover:bg-slate-800 border border-slate-800 text-slate-300 hover:text-white transition"
                        @click="refreshPage"
                    >
                        <RefreshCw class="w-4 h-4" />
                    </button>

                    <button
                        v-if="props.showAddDeviceButton"
                        type="button"
                        class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-500 text-white text-xs font-semibold shadow-sm shadow-blue-600/20 transition"
                        @click="handleAddDeviceClick"
                    >
                        <Plus class="w-4 h-4" />
                        <span>Add Device</span>
                    </button>

                    <div v-if="user" class="flex items-center gap-2.5 pl-2 ml-1 border-l border-slate-800">
                        <div class="w-8 h-8 rounded-full bg-indigo-600/30 border border-indigo-500/40 flex items-center justify-center text-xs font-bold text-indigo-300">
                            {{ user.name.charAt(0).toUpperCase() }}
                        </div>
                        <div class="hidden md:block leading-tight">
                            <div class="text-xs font-semibold text-slate-100">{{ user.name }}</div>
                            <div class="text-[10px] text-slate-400">ผู้ดูแลระบบสูงสุด</div>
                        </div>
                        <button
                            type="button"
                            title="ออกจากระบบ"
                            class="p-1.5 rounded-lg text-slate-400 hover:text-rose-400 hover:bg-slate-800/70 transition"
                            @click="logout"
                        >
                            <LogOut class="w-4 h-4" />
                        </button>
                    </div>
                </div>
            </header>

            <!-- Flash Banners -->
            <div v-if="flashSuccess || flashError" class="px-6 pt-4">
                <div
                    v-if="flashSuccess"
                    class="px-4 py-2.5 rounded-lg bg-emerald-500/10 border border-emerald-500/30 text-emerald-300 text-xs flex items-center justify-between"
                >
                    <span>{{ flashSuccess }}</span>
                </div>
                <div
                    v-if="flashError"
                    class="px-4 py-2.5 rounded-lg bg-rose-500/10 border border-rose-500/30 text-rose-300 text-xs flex items-center justify-between"
                >
                    <span>{{ flashError }}</span>
                </div>
            </div>

            <!-- Page Body -->
            <main class="flex-1 p-6 overflow-x-hidden">
                <slot />
            </main>
        </div>
    </div>
</template>
