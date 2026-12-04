<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Cable, Cpu, Crosshair, Layers, Network, Search, Server } from 'lucide-vue-next';

interface PortMacRow {
    id: number;
    switch_id: number;
    switch_name: string;
    switch_ip: string | null;
    interface_id: number | null;
    if_name: string;
    if_alias: string | null;
    speed_mbps: number;
    is_uplink: boolean;
    vlan_id: number | null;
    mac_address: string;
    ip_address: string | null;
    vendor_oui: string | null;
    matched_device: {
        id: number;
        name: string;
        device_type: string;
        status: string;
    } | null;
    last_seen_at: string | null;
}

const props = defineProps<{
    entries: PortMacRow[];
    switches: Array<{ id: number; name: string; ip_address: string | null }>;
    vlans: number[];
    filters: {
        search: string;
        switch_id: string;
        vlan: string;
        port_role: string;
    };
    stats: {
        total_entries: number;
        resolved_arp: number;
        matched_devices: number;
        vlan_count: number;
    };
}>();

const search = ref(props.filters.search || '');
const switchId = ref(props.filters.switch_id || 'all');
const vlan = ref(props.filters.vlan || 'all');
const portRole = ref(props.filters.port_role || 'all');

function applyFilters() {
    router.get(
        '/network/port-mac',
        {
            search: search.value || undefined,
            switch_id: switchId.value !== 'all' ? switchId.value : undefined,
            vlan: vlan.value !== 'all' ? vlan.value : undefined,
            port_role: portRole.value !== 'all' ? portRole.value : undefined,
        },
        { preserveState: true, preserveScroll: true }
    );
}

function resetFilters() {
    search.value = '';
    switchId.value = 'all';
    vlan.value = 'all';
    portRole.value = 'all';
    router.get('/network/port-mac');
}
</script>

<template>
    <Head title="เครือข่าย: พอร์ต / MAC / ARP" />

    <AppLayout title="เครือข่าย: ตารางค้นหาพอร์ต / MAC Address / ARP">
        <div class="space-y-5">
            <!-- Top KPI Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                <div class="bg-[#111827] border border-slate-800 rounded-xl p-4 flex items-center justify-between">
                    <div>
                        <div class="text-xs text-slate-400">รายการ MAC ทั้งหมด (FDB)</div>
                        <div class="text-2xl font-bold text-slate-100 mt-1">{{ stats.total_entries }}</div>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-blue-500/15 border border-blue-500/30 flex items-center justify-center text-blue-400">
                        <Cable class="w-5 h-5" />
                    </div>
                </div>

                <div class="bg-[#111827] border border-slate-800 rounded-xl p-4 flex items-center justify-between">
                    <div>
                        <div class="text-xs text-slate-400">จับคู่ IP จาก ARP สำเร็จ</div>
                        <div class="text-2xl font-bold text-emerald-400 mt-1">{{ stats.resolved_arp }}</div>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-emerald-500/15 border border-emerald-500/30 flex items-center justify-center text-emerald-400">
                        <Network class="w-5 h-5" />
                    </div>
                </div>

                <div class="bg-[#111827] border border-slate-800 rounded-xl p-4 flex items-center justify-between">
                    <div>
                        <div class="text-xs text-slate-400">ตรงกับอุปกรณ์ในระบบ</div>
                        <div class="text-2xl font-bold text-cyan-400 mt-1">{{ stats.matched_devices }}</div>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-cyan-500/15 border border-cyan-500/30 flex items-center justify-center text-cyan-400">
                        <Server class="w-5 h-5" />
                    </div>
                </div>

                <div class="bg-[#111827] border border-slate-800 rounded-xl p-4 flex items-center justify-between">
                    <div>
                        <div class="text-xs text-slate-400">จำนวน VLAN ที่พบ</div>
                        <div class="text-2xl font-bold text-indigo-400 mt-1">{{ stats.vlan_count }}</div>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-indigo-500/15 border border-indigo-500/30 flex items-center justify-center text-indigo-400">
                        <Layers class="w-5 h-5" />
                    </div>
                </div>
            </div>

            <!-- Filter & Search Bar -->
            <form
                class="bg-[#111827] border border-slate-800 rounded-xl p-3.5 flex flex-wrap items-center justify-between gap-3 text-xs"
                @submit.prevent="applyFilters"
            >
                <div class="flex flex-wrap items-center gap-2.5 flex-1">
                    <div class="relative w-full sm:w-80">
                        <Search class="w-4 h-4 text-slate-500 absolute left-3 top-1/2 -translate-y-1/2" />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="ค้นหา MAC (เช่น 00:50:56 หรือ 0050.56), IP, พอร์ต, OUI..."
                            class="w-full pl-9 pr-3 py-2 rounded-lg bg-slate-950 border border-slate-800 text-slate-100 placeholder-slate-500 focus:outline-none focus:border-emerald-500"
                        />
                    </div>

                    <select
                        v-model="switchId"
                        class="px-3 py-2 rounded-lg bg-slate-950 border border-slate-800 text-slate-200"
                        @change="applyFilters"
                    >
                        <option value="all">ทุกสวิตช์ต้นทาง</option>
                        <option v-for="sw in switches" :key="sw.id" :value="String(sw.id)">
                            {{ sw.name }} ({{ sw.ip_address || '—' }})
                        </option>
                    </select>

                    <select
                        v-model="vlan"
                        class="px-3 py-2 rounded-lg bg-slate-950 border border-slate-800 text-slate-200"
                        @change="applyFilters"
                    >
                        <option value="all">ทุก VLAN</option>
                        <option v-for="v in vlans" :key="v" :value="String(v)">
                            VLAN {{ v }}
                        </option>
                    </select>

                    <select
                        v-model="portRole"
                        class="px-3 py-2 rounded-lg bg-slate-950 border border-slate-800 text-slate-200"
                        @change="applyFilters"
                    >
                        <option value="all">ทุกชนิดพอร์ต</option>
                        <option value="access">เฉพาะพอร์ตปลายทาง (Access Port)</option>
                        <option value="uplink">เฉพาะพอร์ต Uplink Trunk</option>
                    </select>
                </div>

                <div class="flex items-center gap-2">
                    <button
                        type="submit"
                        class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-semibold transition"
                    >
                        ค้นหา
                    </button>
                    <button
                        type="button"
                        class="px-3 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 transition"
                        @click="resetFilters"
                    >
                        ล้างตัวกรอง
                    </button>
                </div>
            </form>

            <!-- MAC / ARP Lookup Table -->
            <div class="bg-[#111827] border border-slate-800 rounded-xl overflow-hidden shadow-lg">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="border-b border-slate-800 bg-slate-900/80 text-[11px] uppercase tracking-wider text-slate-400">
                                <th class="py-3 px-4">MAC Address / Vendor OUI</th>
                                <th class="py-3 px-4">IP Address (ARP)</th>
                                <th class="py-3 px-4">อุปกรณ์ปลายทางที่ตรวจพบ</th>
                                <th class="py-3 px-4">สวิตช์ที่เสียบ</th>
                                <th class="py-3 px-4">พอร์ต / ความเร็ว</th>
                                <th class="py-3 px-4">VLAN</th>
                                <th class="py-3 px-4 text-right">ผังเครือข่าย</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800/80">
                            <tr v-for="row in entries" :key="row.id" class="hover:bg-slate-800/40 transition">
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <div class="font-mono font-semibold text-slate-100">{{ row.mac_address }}</div>
                                    <div class="text-[11px] text-slate-400 flex items-center gap-1 mt-0.5">
                                        <Cpu class="w-3 h-3 text-slate-500" />
                                        <span>{{ row.vendor_oui || 'Unknown Vendor OUI' }}</span>
                                    </div>
                                </td>

                                <td class="py-3 px-4 font-mono whitespace-nowrap">
                                    <span v-if="row.ip_address" class="text-emerald-300 font-medium">
                                        {{ row.ip_address }}
                                    </span>
                                    <span v-else class="text-slate-500">L2 Only</span>
                                </td>

                                <td class="py-3 px-4">
                                    <div v-if="row.matched_device" class="inline-flex items-center gap-2 px-2.5 py-1 rounded-lg bg-slate-900 border border-slate-700">
                                        <span
                                            class="w-2 h-2 rounded-full"
                                            :class="row.matched_device.status === 'down' ? 'bg-rose-500' : 'bg-emerald-400'"
                                        ></span>
                                        <span class="font-semibold text-slate-100">{{ row.matched_device.name }}</span>
                                        <span class="text-[10px] uppercase font-mono text-slate-400">
                                            {{ row.matched_device.device_type }}
                                        </span>
                                    </div>
                                    <span v-else class="text-slate-500 text-[11px]">Client / Endpoint ทั่วไป</span>
                                </td>

                                <td class="py-3 px-4 whitespace-nowrap">
                                    <div class="font-semibold text-slate-200">{{ row.switch_name }}</div>
                                    <div class="font-mono text-[11px] text-slate-500">{{ row.switch_ip || '' }}</div>
                                </td>

                                <td class="py-3 px-4 whitespace-nowrap font-mono">
                                    <div class="flex items-center gap-1.5">
                                        <span class="text-sky-300 font-semibold">{{ row.if_name }}</span>
                                        <span
                                            v-if="row.is_uplink"
                                            class="text-[10px] px-1.5 py-0.5 rounded bg-blue-500/15 text-blue-300 border border-blue-500/30"
                                        >
                                            Uplink
                                        </span>
                                        <span
                                            v-else
                                            class="text-[10px] px-1.5 py-0.5 rounded bg-emerald-500/10 text-emerald-300 border border-emerald-500/20"
                                        >
                                            Access
                                        </span>
                                    </div>
                                    <div class="text-[10px] text-slate-400">
                                        {{ row.speed_mbps >= 1000 ? `${row.speed_mbps / 1000} Gbps` : `${row.speed_mbps} Mbps` }}
                                    </div>
                                </td>

                                <td class="py-3 px-4 whitespace-nowrap font-mono">
                                    <span v-if="row.vlan_id" class="px-2 py-0.5 rounded bg-slate-800 text-slate-200 border border-slate-700">
                                        VLAN {{ row.vlan_id }}
                                    </span>
                                    <span v-else class="text-slate-500">—</span>
                                </td>

                                <td class="py-3 px-4 text-right whitespace-nowrap">
                                    <Link
                                        :href="`/topology?focus_device=${row.matched_device?.id ?? row.switch_id}`"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-[11px] text-slate-200 transition"
                                    >
                                        <Crosshair class="w-3.5 h-3.5 text-emerald-400" />
                                        <span>ดูบนผัง</span>
                                    </Link>
                                </td>
                            </tr>

                            <tr v-if="entries.length === 0">
                                <td colspan="7" class="py-10 text-center text-slate-500">
                                    ไม่พบข้อมูล MAC / ARP ที่ตรงกับคำค้นหา
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
