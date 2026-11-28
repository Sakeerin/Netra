<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { DeviceItem, DeviceType, SnmpProbeResponse, SnmpVersion } from '@/types/topology';
import {
    CheckCircle2,
    Cpu,
    Edit3,
    HardDrive,
    Loader2,
    Lock,
    Phone,
    Play,
    Plus,
    Radio,
    Router,
    Search,
    Server,
    Shield,
    Trash2,
    Wifi,
    X,
    XCircle,
} from 'lucide-vue-next';

const props = defineProps<{
    devices: DeviceItem[];
    filters: {
        search: string;
        status: string;
        type: string;
    };
    stats: {
        total: number;
        up: number;
        warning: number;
        down: number;
        external: number;
    };
    deviceTypes: DeviceType[];
}>();

const searchQuery = ref(props.filters.search || '');
const statusFilter = ref(props.filters.status || 'all');
const typeFilter = ref(props.filters.type || 'all');

const showModal = ref(false);
const editingDevice = ref<DeviceItem | null>(null);
const probeLoading = ref(false);
const probeResult = ref<SnmpProbeResponse | null>(null);
const rowProbingId = ref<number | null>(null);

const form = useForm({
    name: '',
    ip_address: '',
    mac_address: '',
    device_type: 'switch' as DeviceType,
    vendor: '',
    model: '',
    is_managed: true,
    snmp_version: 'v2c' as SnmpVersion,
    snmp_port: 161,
    snmp_community: 'public',
    snmp_username: '',
    snmp_security_level: 'authPriv' as 'noAuthNoPriv' | 'authNoPriv' | 'authPriv',
    snmp_auth_protocol: 'SHA' as 'MD5' | 'SHA' | 'SHA256' | 'SHA512',
    snmp_auth_passphrase: '',
    snmp_priv_protocol: 'AES' as 'DES' | 'AES' | 'AES192' | 'AES256',
    snmp_priv_passphrase: '',
});

const deviceTypeLabels: Record<DeviceType, string> = {
    switch: 'Switch',
    firewall: 'Firewall',
    router: 'Router',
    ap: 'Access Point',
    server: 'Server',
    nas: 'NAS Storage',
    hypervisor: 'Hypervisor',
    idrac: 'iDRAC / iLO',
    ip_phone: 'IP Phone',
    unknown: 'Unknown',
};

const filteredDevices = computed(() => {
    return props.devices.filter((d) => {
        if (statusFilter.value !== 'all') {
            if (statusFilter.value === 'down' && d.status !== 'down' && d.status !== 'critical') {
                return false;
            } else if (statusFilter.value !== 'down' && d.status !== statusFilter.value) {
                return false;
            }
        }
        if (typeFilter.value !== 'all' && d.device_type !== typeFilter.value) {
            return false;
        }
        if (searchQuery.value.trim() !== '') {
            const q = searchQuery.value.toLowerCase().trim();
            const hay = `${d.name} ${d.ip_address ?? ''} ${d.sys_name ?? ''} ${d.vendor ?? ''} ${d.model ?? ''} ${d.mac_address ?? ''}`.toLowerCase();
            if (!hay.includes(q)) return false;
        }
        return true;
    });
});

onMounted(() => {
    const params = new URLSearchParams(window.location.search);
    if (params.get('create') === '1') {
        openCreateModal();
    }
});

function openCreateModal() {
    editingDevice.value = null;
    probeResult.value = null;
    form.reset();
    form.clearErrors();
    form.device_type = 'switch';
    form.is_managed = true;
    form.snmp_version = 'v2c';
    form.snmp_port = 161;
    form.snmp_community = 'public';
    showModal.value = true;
}

function openEditModal(device: DeviceItem) {
    editingDevice.value = device;
    probeResult.value = null;
    form.clearErrors();
    form.name = device.name;
    form.ip_address = device.ip_address ?? '';
    form.mac_address = device.mac_address ?? '';
    form.device_type = device.device_type;
    form.vendor = device.vendor ?? '';
    form.model = device.model ?? '';
    form.is_managed = device.is_managed;
    form.snmp_version = device.snmp_version ?? 'v2c';
    form.snmp_port = device.snmp_port || 161;
    form.snmp_community = '';
    form.snmp_username = device.snmp_username_hint ?? '';
    form.snmp_security_level = device.snmp_security_level ?? 'authPriv';
    form.snmp_auth_protocol = device.snmp_auth_protocol ?? 'SHA';
    form.snmp_auth_passphrase = '';
    form.snmp_priv_protocol = device.snmp_priv_protocol ?? 'AES';
    form.snmp_priv_passphrase = '';
    showModal.value = true;
}

function closeModal() {
    showModal.value = false;
    probeResult.value = null;
}

function submitDevice() {
    if (editingDevice.value) {
        form.put(`/devices/${editingDevice.value.id}`, {
            preserveScroll: true,
            onSuccess: () => closeModal(),
        });
    } else {
        form.post('/devices', {
            preserveScroll: true,
            onSuccess: () => closeModal(),
        });
    }
}

function confirmDelete(device: DeviceItem) {
    if (!window.confirm(`ยืนยันการลบอุปกรณ์ "${device.name}" (${device.ip_address ?? 'External'}) ออกจากระบบ?`)) {
        return;
    }
    router.delete(`/devices/${device.id}`, { preserveScroll: true });
}

async function runSnmpTest() {
    if (!form.ip_address) {
        probeResult.value = {
            reachable: false,
            protocol: form.snmp_version,
            latency_ms: null,
            sys_name: null,
            sys_descr: null,
            sys_object_id: null,
            sys_uptime_ticks: null,
            inferred: null,
            message: 'กรุณาระบุ IP Address ก่อนทดสอบการเชื่อมต่อ',
        };
        return;
    }

    probeLoading.value = true;
    probeResult.value = null;

    try {
        const { data } = await axios.post<SnmpProbeResponse>('/devices/test-snmp', {
            device_id: editingDevice.value?.id ?? null,
            ip_address: form.ip_address,
            snmp_version: form.snmp_version,
            snmp_port: form.snmp_port,
            snmp_community: form.snmp_community || null,
            snmp_username: form.snmp_username || null,
            snmp_security_level: form.snmp_security_level,
            snmp_auth_protocol: form.snmp_auth_protocol,
            snmp_auth_passphrase: form.snmp_auth_passphrase || null,
            snmp_priv_protocol: form.snmp_priv_protocol,
            snmp_priv_passphrase: form.snmp_priv_passphrase || null,
        });

        probeResult.value = data;

        if (data.reachable) {
            if (!form.name && data.sys_name) {
                form.name = data.sys_name;
            }
            if (data.inferred) {
                if (data.inferred.device_type !== 'unknown') {
                    form.device_type = data.inferred.device_type;
                }
                if (!form.vendor && data.inferred.vendor) {
                    form.vendor = data.inferred.vendor;
                }
                if (!form.model && data.inferred.model) {
                    form.model = data.inferred.model;
                }
            }
        }
    } catch (err: unknown) {
        const msg = axios.isAxiosError(err)
            ? (err.response?.data?.message ?? err.message)
            : 'เกิดข้อผิดพลาดในการเชื่อมต่อ';
        probeResult.value = {
            reachable: false,
            protocol: form.snmp_version,
            latency_ms: null,
            sys_name: null,
            sys_descr: null,
            sys_object_id: null,
            sys_uptime_ticks: null,
            inferred: null,
            message: msg,
        };
    } finally {
        probeLoading.value = false;
    }
}

async function quickProbeRow(device: DeviceItem) {
    if (!device.ip_address) return;
    rowProbingId.value = device.id;
    try {
        const { data } = await axios.post<SnmpProbeResponse>('/devices/test-snmp', {
            device_id: device.id,
            ip_address: device.ip_address,
            snmp_version: device.snmp_version || 'none',
            snmp_port: device.snmp_port || 161,
        });
        window.alert(`${device.name} (${device.ip_address})\n${data.message}${data.sys_descr ? `\nsysDescr: ${data.sys_descr}` : ''}`);
    } catch {
        window.alert(`ไม่สามารถทดสอบ ${device.name} ได้`);
    } finally {
        rowProbingId.value = null;
    }
}

function statusBadge(status: string) {
    switch (status) {
        case 'up':
            return { label: 'ปกติ (Up)', dot: 'bg-emerald-400', cls: 'bg-emerald-500/10 text-emerald-300 border-emerald-500/30' };
        case 'warning':
            return { label: 'เฝ้าระวัง', dot: 'bg-amber-400', cls: 'bg-amber-500/10 text-amber-300 border-amber-500/30' };
        case 'down':
        case 'critical':
            return { label: 'ออฟไลน์ (Down)', dot: 'bg-rose-500', cls: 'bg-rose-500/10 text-rose-300 border-rose-500/30' };
        default:
            return { label: 'รอโพลล์', dot: 'bg-slate-400', cls: 'bg-slate-800 text-slate-300 border-slate-700' };
    }
}

function typeIcon(type: DeviceType) {
    switch (type) {
        case 'firewall':
            return Shield;
        case 'router':
            return Router;
        case 'ap':
            return Wifi;
        case 'nas':
            return HardDrive;
        case 'hypervisor':
        case 'idrac':
            return Cpu;
        case 'ip_phone':
            return Phone;
        default:
            return Server;
    }
}

function formatUptime(ticks: number | null): string {
    if (!ticks || ticks <= 0) return '—';
    const totalSec = Math.floor(ticks / 100);
    const days = Math.floor(totalSec / 86400);
    const hours = Math.floor((totalSec % 86400) / 3600);
    if (days > 0) return `${days}d ${hours}h`;
    const mins = Math.floor((totalSec % 3600) / 60);
    return `${hours}h ${mins}m`;
}
</script>

<template>
    <Head title="อุปกรณ์เครือข่าย (Inventory)" />

    <AppLayout title="อุปกรณ์เครือข่าย (Device Inventory &amp; SNMP Credentials)" @open-add-device="openCreateModal">
        <div class="space-y-4">
            <!-- NOC Summary Status Strip (Inspired by Reference Diagram Bar) -->
            <div class="flex flex-wrap items-center gap-2 text-xs">
                <button
                    type="button"
                    class="px-3 py-1.5 rounded-lg border transition flex items-center gap-2"
                    :class="statusFilter === 'all' ? 'bg-slate-800 border-slate-600 text-white' : 'bg-[#111827] border-slate-800 text-slate-300 hover:border-slate-700'"
                    @click="statusFilter = 'all'"
                >
                    <span>อุปกรณ์ทั้งหมด</span>
                    <span class="font-bold text-white">{{ stats.total }}</span>
                </button>

                <button
                    type="button"
                    class="px-3 py-1.5 rounded-lg border transition flex items-center gap-2"
                    :class="statusFilter === 'up' ? 'bg-emerald-500/20 border-emerald-500/50 text-emerald-200' : 'bg-[#111827] border-slate-800 text-slate-300 hover:border-emerald-500/30'"
                    @click="statusFilter = 'up'"
                >
                    <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                    <span>ออนไลน์</span>
                    <span class="font-bold text-emerald-400">{{ stats.up }}</span>
                </button>

                <button
                    type="button"
                    class="px-3 py-1.5 rounded-lg border transition flex items-center gap-2"
                    :class="statusFilter === 'warning' ? 'bg-amber-500/20 border-amber-500/50 text-amber-200' : 'bg-[#111827] border-slate-800 text-slate-300 hover:border-amber-500/30'"
                    @click="statusFilter = 'warning'"
                >
                    <span class="w-2 h-2 rounded-full bg-amber-400"></span>
                    <span>เฝ้าระวัง</span>
                    <span class="font-bold text-amber-400">{{ stats.warning }}</span>
                </button>

                <button
                    type="button"
                    class="px-3 py-1.5 rounded-lg border transition flex items-center gap-2"
                    :class="statusFilter === 'down' ? 'bg-rose-500/20 border-rose-500/50 text-rose-200' : 'bg-[#111827] border-slate-800 text-slate-300 hover:border-rose-500/30'"
                    @click="statusFilter = 'down'"
                >
                    <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                    <span>อุปกรณ์ดับ/วิกฤต</span>
                    <span class="font-bold text-rose-400">{{ stats.down }}</span>
                </button>

                <div class="px-3 py-1.5 rounded-lg bg-[#111827] border border-slate-800 text-slate-400 flex items-center gap-2">
                    <span>อุปกรณ์นอกระบบ (LLDP)</span>
                    <span class="font-semibold text-slate-200">{{ stats.external }}</span>
                </div>
            </div>

            <!-- Filter & Search Toolbar -->
            <div class="bg-[#111827] border border-slate-800 rounded-xl p-3 flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-3 flex-1 min-w-[240px]">
                    <div class="relative w-full sm:w-72">
                        <Search class="w-4 h-4 text-slate-500 absolute left-3 top-1/2 -translate-y-1/2" />
                        <input
                            v-model="searchQuery"
                            type="text"
                            placeholder="ค้นหาอุปกรณ์ / IP / Vendor..."
                            class="w-full pl-9 pr-3 py-1.5 rounded-lg bg-slate-950 border border-slate-800 text-xs text-slate-100 placeholder-slate-500 focus:outline-none focus:border-emerald-500"
                        />
                    </div>

                    <select
                        v-model="typeFilter"
                        class="px-3 py-1.5 rounded-lg bg-slate-950 border border-slate-800 text-xs text-slate-200 focus:outline-none focus:border-emerald-500"
                    >
                        <option value="all">ทุกประเภทอุปกรณ์</option>
                        <option v-for="t in deviceTypes" :key="t" :value="t">
                            {{ deviceTypeLabels[t] }}
                        </option>
                    </select>
                </div>

                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold transition"
                    @click="openCreateModal"
                >
                    <Plus class="w-4 h-4" />
                    <span>เพิ่มอุปกรณ์ใหม่</span>
                </button>
            </div>

            <!-- Inventory Table -->
            <div class="bg-[#111827] border border-slate-800 rounded-xl overflow-hidden shadow-lg">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="border-b border-slate-800 bg-slate-900/70 text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                                <th class="py-3 px-4">สถานะ</th>
                                <th class="py-3 px-4">ชื่ออุปกรณ์ / รุ่น</th>
                                <th class="py-3 px-4">IP / MAC Address</th>
                                <th class="py-3 px-4">ประเภท / ยี่ห้อ</th>
                                <th class="py-3 px-4">โปรโตคอล SNMP</th>
                                <th class="py-3 px-4">Latency / Uptime</th>
                                <th class="py-3 px-4 text-right">จัดการ</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800/80 text-xs">
                            <tr
                                v-for="device in filteredDevices"
                                :key="device.id"
                                class="hover:bg-slate-800/40 transition-colors"
                            >
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <span
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-medium border"
                                        :class="statusBadge(device.status).cls"
                                    >
                                        <span class="w-1.5 h-1.5 rounded-full" :class="statusBadge(device.status).dot"></span>
                                        {{ statusBadge(device.status).label }}
                                    </span>
                                </td>

                                <td class="py-3 px-4">
                                    <div class="flex items-center gap-2.5">
                                        <div
                                            class="w-8 h-8 rounded-lg border flex items-center justify-center shrink-0"
                                            :class="
                                                device.status === 'down'
                                                    ? 'bg-rose-500/10 border-rose-500/40 text-rose-400'
                                                    : 'bg-emerald-500/10 border-emerald-500/30 text-emerald-400'
                                            "
                                        >
                                            <component :is="typeIcon(device.device_type)" class="w-4 h-4" />
                                        </div>
                                        <div>
                                            <div class="font-semibold text-slate-100 flex items-center gap-1.5">
                                                {{ device.name }}
                                                <span
                                                    v-if="!device.is_managed"
                                                    class="text-[10px] px-1.5 py-0.5 rounded bg-slate-800 text-slate-400 border border-slate-700"
                                                >
                                                    LLDP External
                                                </span>
                                            </div>
                                            <div class="text-[11px] text-slate-400 truncate max-w-xs">
                                                {{ device.model || device.sys_name || '—' }}
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                <td class="py-3 px-4 font-mono whitespace-nowrap">
                                    <div class="text-slate-200">{{ device.ip_address || '—' }}</div>
                                    <div class="text-[10px] text-slate-500">{{ device.mac_address || '' }}</div>
                                </td>

                                <td class="py-3 px-4 whitespace-nowrap">
                                    <div class="text-slate-200">{{ deviceTypeLabels[device.device_type] }}</div>
                                    <div class="text-[11px] text-slate-400">{{ device.vendor || '—' }}</div>
                                </td>

                                <td class="py-3 px-4 whitespace-nowrap">
                                    <div v-if="!device.is_managed" class="text-slate-500 text-[11px]">
                                        Unmanaged (LLDP)
                                    </div>
                                    <div v-else-if="device.snmp_version === 'none'" class="text-slate-400 text-[11px]">
                                        ICMP Ping Only
                                    </div>
                                    <div v-else class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded bg-slate-900 border border-slate-700 text-slate-200 font-mono text-[11px]">
                                        <Lock v-if="device.has_snmp_credentials" class="w-3 h-3 text-emerald-400" />
                                        <span>SNMP {{ device.snmp_version.toUpperCase() }}</span>
                                        <span class="text-slate-500">:{{ device.snmp_port }}</span>
                                    </div>
                                </td>

                                <td class="py-3 px-4 whitespace-nowrap font-mono">
                                    <div class="text-slate-200">
                                        {{ device.latency_ms !== null ? `${device.latency_ms.toFixed(2)} ms` : '—' }}
                                    </div>
                                    <div class="text-[10px] text-slate-500">
                                        Up: {{ formatUptime(device.sys_uptime_ticks) }}
                                    </div>
                                </td>

                                <td class="py-3 px-4 whitespace-nowrap text-right">
                                    <div class="inline-flex items-center gap-1">
                                        <button
                                            v-if="device.ip_address"
                                            type="button"
                                            title="ทดสอบการเชื่อมต่อ SNMP / Ping"
                                            :disabled="rowProbingId === device.id"
                                            class="p-1.5 rounded-lg text-slate-400 hover:text-emerald-400 hover:bg-slate-800 transition"
                                            @click="quickProbeRow(device)"
                                        >
                                            <Loader2 v-if="rowProbingId === device.id" class="w-4 h-4 animate-spin text-emerald-400" />
                                            <Radio v-else class="w-4 h-4" />
                                        </button>
                                        <button
                                            type="button"
                                            title="แก้ไขอุปกรณ์"
                                            class="p-1.5 rounded-lg text-slate-400 hover:text-blue-400 hover:bg-slate-800 transition"
                                            @click="openEditModal(device)"
                                        >
                                            <Edit3 class="w-4 h-4" />
                                        </button>
                                        <button
                                            type="button"
                                            title="ลบอุปกรณ์"
                                            class="p-1.5 rounded-lg text-slate-400 hover:text-rose-400 hover:bg-slate-800 transition"
                                            @click="confirmDelete(device)"
                                        >
                                            <Trash2 class="w-4 h-4" />
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <tr v-if="filteredDevices.length === 0">
                                <td colspan="7" class="py-10 text-center text-slate-500">
                                    ไม่พบอุปกรณ์ที่ตรงกับเงื่อนไขการค้นหา
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Add / Edit Device Modal -->
        <div
            v-if="showModal"
            class="fixed inset-0 z-50 bg-black/70 backdrop-blur-sm flex items-center justify-center p-4 overflow-y-auto"
            @click.self="closeModal"
        >
            <div class="w-full max-w-2xl bg-[#111827] border border-slate-700 rounded-2xl shadow-2xl overflow-hidden my-8">
                <!-- Modal Header -->
                <div class="px-6 py-4 bg-slate-900/90 border-b border-slate-800 flex items-center justify-between">
                    <div>
                        <h2 class="text-sm font-bold text-slate-100">
                            {{ editingDevice ? `แก้ไขอุปกรณ์: ${editingDevice.name}` : 'เพิ่มอุปกรณ์เครือข่ายใหม่ (Add Monitored Device)' }}
                        </h2>
                        <p class="text-[11px] text-slate-400 mt-0.5">
                            ข้อมูล SNMP Credentials จะถูกเข้ารหัสด้วย AES-256 (`Crypt::encryptString`) ก่อนบันทึกลงฐานข้อมูล
                        </p>
                    </div>
                    <button
                        type="button"
                        class="p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800"
                        @click="closeModal"
                    >
                        <X class="w-4 h-4" />
                    </button>
                </div>

                <!-- Modal Form -->
                <form class="p-6 space-y-5 text-xs" @submit.prevent="submitDevice">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-slate-300 font-medium mb-1">ชื่ออุปกรณ์ (Hostname / Label) *</label>
                            <input
                                v-model="form.name"
                                type="text"
                                required
                                placeholder="เช่น Cisco C1300-24XS"
                                class="w-full px-3 py-2 rounded-lg bg-slate-950 border border-slate-800 text-slate-100 focus:outline-none focus:border-emerald-500"
                            />
                            <p v-if="form.errors.name" class="mt-1 text-rose-400">{{ form.errors.name }}</p>
                        </div>

                        <div>
                            <label class="block text-slate-300 font-medium mb-1">IP Address (Management IP) *</label>
                            <input
                                v-model="form.ip_address"
                                type="text"
                                :required="form.is_managed"
                                placeholder="เช่น 10.0.1.200"
                                class="w-full px-3 py-2 rounded-lg bg-slate-950 border border-slate-800 font-mono text-slate-100 focus:outline-none focus:border-emerald-500"
                            />
                            <p v-if="form.errors.ip_address" class="mt-1 text-rose-400">{{ form.errors.ip_address }}</p>
                        </div>

                        <div>
                            <label class="block text-slate-300 font-medium mb-1">ประเภทอุปกรณ์ *</label>
                            <select
                                v-model="form.device_type"
                                class="w-full px-3 py-2 rounded-lg bg-slate-950 border border-slate-800 text-slate-100 focus:outline-none focus:border-emerald-500"
                            >
                                <option v-for="t in deviceTypes" :key="t" :value="t">
                                    {{ deviceTypeLabels[t] }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-slate-300 font-medium mb-1">MAC Address (ถ้าทราบ)</label>
                            <input
                                v-model="form.mac_address"
                                type="text"
                                placeholder="00:1a:2b:3c:4d:5e"
                                class="w-full px-3 py-2 rounded-lg bg-slate-950 border border-slate-800 font-mono text-slate-100 focus:outline-none focus:border-emerald-500"
                            />
                            <p v-if="form.errors.mac_address" class="mt-1 text-rose-400">{{ form.errors.mac_address }}</p>
                        </div>

                        <div>
                            <label class="block text-slate-300 font-medium mb-1">ยี่ห้อ (Vendor)</label>
                            <input
                                v-model="form.vendor"
                                type="text"
                                placeholder="Cisco, Dell, Aruba, Fortinet..."
                                class="w-full px-3 py-2 rounded-lg bg-slate-950 border border-slate-800 text-slate-100 focus:outline-none focus:border-emerald-500"
                            />
                        </div>

                        <div>
                            <label class="block text-slate-300 font-medium mb-1">รุ่น (Model)</label>
                            <input
                                v-model="form.model"
                                type="text"
                                placeholder="C1300-24XS, X1026P..."
                                class="w-full px-3 py-2 rounded-lg bg-slate-950 border border-slate-800 text-slate-100 focus:outline-none focus:border-emerald-500"
                            />
                        </div>
                    </div>

                    <!-- SNMP Configuration Box -->
                    <div class="p-4 rounded-xl bg-slate-950/80 border border-slate-800 space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="font-semibold text-slate-200 flex items-center gap-2">
                                <Lock class="w-3.5 h-3.5 text-emerald-400" />
                                <span>ตั้งค่าการดึงข้อมูล SNMP &amp; ICMP</span>
                            </div>

                            <label class="inline-flex items-center gap-2 text-slate-300 cursor-pointer">
                                <input
                                    v-model="form.is_managed"
                                    type="checkbox"
                                    class="rounded bg-slate-900 border-slate-700 text-emerald-500"
                                />
                                <span>เปิดให้ Poller ตรวจสอบอัตโนมัติ (Managed)</span>
                            </label>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div class="sm:col-span-2">
                                <label class="block text-slate-400 mb-1">โปรโตคอลตรวจสอบ</label>
                                <select
                                    v-model="form.snmp_version"
                                    class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-slate-100"
                                >
                                    <option value="v2c">SNMP v2c (Community String)</option>
                                    <option value="v3">SNMP v3 (USM Auth / Priv)</option>
                                    <option value="none">ICMP Ping เท่านั้น (ไม่ใช้ SNMP)</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-slate-400 mb-1">SNMP UDP Port</label>
                                <input
                                    v-model.number="form.snmp_port"
                                    type="number"
                                    min="1"
                                    max="65535"
                                    class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 font-mono text-slate-100"
                                />
                            </div>
                        </div>

                        <!-- SNMP v2c -->
                        <div v-if="form.snmp_version === 'v2c'">
                            <label class="block text-slate-400 mb-1">
                                Read-Only Community String
                                <span v-if="editingDevice?.has_snmp_credentials" class="text-emerald-400 ml-1">
                                    (บันทึกไว้แล้ว — เว้นว่างหากไม่ต้องการเปลี่ยน)
                                </span>
                            </label>
                            <input
                                v-model="form.snmp_community"
                                type="password"
                                autocomplete="off"
                                :placeholder="editingDevice?.has_snmp_credentials ? '•••••••• (ใช้ค่าเดิมที่เข้ารหัสไว้)' : 'เช่น public หรือ netra_ro'"
                                class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 font-mono text-slate-100"
                            />
                            <p v-if="form.errors.snmp_community" class="mt-1 text-rose-400">{{ form.errors.snmp_community }}</p>
                        </div>

                        <!-- SNMP v3 -->
                        <div v-if="form.snmp_version === 'v3'" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-slate-400 mb-1">SNMPv3 Username *</label>
                                <input
                                    v-model="form.snmp_username"
                                    type="text"
                                    placeholder="netra_snmpv3"
                                    class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 font-mono text-slate-100"
                                />
                            </div>

                            <div>
                                <label class="block text-slate-400 mb-1">Security Level</label>
                                <select
                                    v-model="form.snmp_security_level"
                                    class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-slate-100"
                                >
                                    <option value="authPriv">authPriv (Authentication + Encryption)</option>
                                    <option value="authNoPriv">authNoPriv (Authentication Only)</option>
                                    <option value="noAuthNoPriv">noAuthNoPriv</option>
                                </select>
                            </div>

                            <template v-if="form.snmp_security_level !== 'noAuthNoPriv'">
                                <div>
                                    <label class="block text-slate-400 mb-1">Auth Protocol</label>
                                    <select
                                        v-model="form.snmp_auth_protocol"
                                        class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-slate-100"
                                    >
                                        <option value="SHA">SHA-1</option>
                                        <option value="SHA256">SHA-256</option>
                                        <option value="SHA512">SHA-512</option>
                                        <option value="MD5">MD5</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-slate-400 mb-1">Auth Passphrase</label>
                                    <input
                                        v-model="form.snmp_auth_passphrase"
                                        type="password"
                                        autocomplete="off"
                                        :placeholder="editingDevice?.has_snmp_credentials ? '•••••••• (เว้นว่างหากใช้ค่าเดิม)' : 'อย่างน้อย 8 ตัวอักษร'"
                                        class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 font-mono text-slate-100"
                                    />
                                </div>
                            </template>

                            <template v-if="form.snmp_security_level === 'authPriv'">
                                <div>
                                    <label class="block text-slate-400 mb-1">Privacy Protocol</label>
                                    <select
                                        v-model="form.snmp_priv_protocol"
                                        class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-slate-100"
                                    >
                                        <option value="AES">AES-128</option>
                                        <option value="AES192">AES-192</option>
                                        <option value="AES256">AES-256</option>
                                        <option value="DES">DES</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-slate-400 mb-1">Privacy Passphrase</label>
                                    <input
                                        v-model="form.snmp_priv_passphrase"
                                        type="password"
                                        autocomplete="off"
                                        :placeholder="editingDevice?.has_snmp_credentials ? '•••••••• (เว้นว่างหากใช้ค่าเดิม)' : 'อย่างน้อย 8 ตัวอักษร'"
                                        class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 font-mono text-slate-100"
                                    />
                                </div>
                            </template>
                        </div>

                        <!-- Test Connection Trigger & Live Diagnostic Box -->
                        <div class="pt-1 flex flex-col gap-3">
                            <div class="flex items-center justify-between">
                                <button
                                    type="button"
                                    :disabled="probeLoading"
                                    class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-600 text-slate-100 font-medium transition disabled:opacity-50"
                                    @click="runSnmpTest"
                                >
                                    <Loader2 v-if="probeLoading" class="w-3.5 h-3.5 animate-spin text-emerald-400" />
                                    <Play v-else class="w-3.5 h-3.5 text-emerald-400" />
                                    <span>{{ probeLoading ? 'กำลังทดสอบการเชื่อมต่อ...' : 'Test SNMP / Ping Connection' }}</span>
                                </button>
                                <span class="text-[11px] text-slate-500">Timeout 2s · Auto-fill รุ่นและประเภทอุปกรณ์</span>
                            </div>

                            <div
                                v-if="probeResult"
                                class="p-3 rounded-lg border text-xs space-y-1"
                                :class="
                                    probeResult.reachable
                                        ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-200'
                                        : 'bg-rose-500/10 border-rose-500/30 text-rose-200'
                                "
                            >
                                <div class="flex items-center gap-2 font-semibold">
                                    <CheckCircle2 v-if="probeResult.reachable" class="w-4 h-4 text-emerald-400 shrink-0" />
                                    <XCircle v-else class="w-4 h-4 text-rose-400 shrink-0" />
                                    <span>{{ probeResult.message }}</span>
                                </div>
                                <div v-if="probeResult.sys_name" class="text-[11px] text-slate-300 font-mono">
                                    sysName: {{ probeResult.sys_name }}
                                </div>
                                <div v-if="probeResult.sys_descr" class="text-[11px] text-slate-400 font-mono break-all">
                                    sysDescr: {{ probeResult.sys_descr }}
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Modal Footer -->
                    <div class="flex items-center justify-end gap-2.5 pt-2 border-t border-slate-800">
                        <button
                            type="button"
                            class="px-4 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 font-medium"
                            @click="closeModal"
                        >
                            ยกเลิก
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="px-5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 disabled:opacity-50 text-white font-semibold shadow-lg shadow-emerald-600/20"
                        >
                            {{ form.processing ? 'กำลังบันทึก...' : editingDevice ? 'บันทึกการแก้ไข' : 'เพิ่มอุปกรณ์เข้าระบบ' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
