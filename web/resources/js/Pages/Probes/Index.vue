<script setup lang="ts">
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    Activity,
    CheckCircle2,
    Cpu,
    Database,
    Edit3,
    Globe,
    Loader2,
    Lock,
    Play,
    Plus,
    RefreshCw,
    Server,
    ShieldAlert,
    Thermometer,
    Trash2,
    X,
} from 'lucide-vue-next';

interface ProbeRow {
    id: number;
    device_id: number | null;
    device_name: string | null;
    name: string;
    probe_type: 'ssl_cert' | 'http' | 'tcp_service' | 'dns' | 'proxmox_api' | 'hardware_sensor';
    service_category: 'ssl' | 'microsoft' | 'database' | 'virtualization' | 'hardware' | 'web';
    target: string;
    port: number | null;
    has_secret_config: boolean;
    api_token_id_hint: string;
    query_domain: string;
    warn_days_before_expiry: number;
    critical_days_before_expiry: number;
    status: 'up' | 'warning' | 'critical' | 'unknown';
    latency_ms: number | null;
    ssl_expires_at: string | null;
    ssl_days_remaining: number | null;
    ssl_issuer: string | null;
    metrics: Record<string, unknown>;
    last_message: string | null;
    is_active: boolean;
    last_checked_at: string | null;
}

const props = defineProps<{
    probes: ProbeRow[];
    stats: {
        total: number;
        up: number;
        warning: number;
        critical: number;
        expiring_ssl: number;
    };
    devices: Array<{ id: number; name: string; ip_address: string | null; device_type: string }>;
    activeCategory: string;
}>();

const showModal = ref(false);
const editingProbe = ref<ProbeRow | null>(null);
const runningProbeId = ref<number | null>(null);

const categories = [
    { key: 'all', label: 'ทั้งหมด' },
    { key: 'ssl', label: 'ใบรับรอง SSL' },
    { key: 'microsoft', label: 'Microsoft / AD / DNS' },
    { key: 'database', label: 'Database (SQL)' },
    { key: 'virtualization', label: 'Proxmox / Hypervisor' },
    { key: 'hardware', label: 'Hardware Sensors (iDRAC)' },
];

const form = useForm({
    device_id: '' as string | number,
    name: '',
    probe_type: 'ssl_cert' as ProbeRow['probe_type'],
    service_category: 'ssl' as ProbeRow['service_category'],
    target: '',
    port: 443 as number | null,
    warn_days_before_expiry: 30,
    critical_days_before_expiry: 7,
    api_token_id: '',
    api_token_secret: '',
    snmp_community: '',
    query_domain: 'google.com',
    is_active: true,
});

function switchCategory(cat: string) {
    router.get('/probes', cat === 'all' ? {} : { category: cat }, {
        preserveState: true,
        preserveScroll: true,
    });
}

function openCreateModal() {
    editingProbe.value = null;
    form.reset();
    form.clearErrors();
    form.probe_type = 'ssl_cert';
    form.service_category = 'ssl';
    form.port = 443;
    showModal.value = true;
}

function openEditModal(p: ProbeRow) {
    editingProbe.value = p;
    form.clearErrors();
    form.device_id = p.device_id ?? '';
    form.name = p.name;
    form.probe_type = p.probe_type;
    form.service_category = p.service_category;
    form.target = p.target;
    form.port = p.port;
    form.warn_days_before_expiry = p.warn_days_before_expiry;
    form.critical_days_before_expiry = p.critical_days_before_expiry;
    form.api_token_id = p.api_token_id_hint || '';
    form.api_token_secret = '';
    form.snmp_community = '';
    form.query_domain = p.query_domain || 'google.com';
    form.is_active = p.is_active;
    showModal.value = true;
}

function onProbeTypeChange() {
    switch (form.probe_type) {
        case 'ssl_cert':
            form.service_category = 'ssl';
            form.port = 443;
            break;
        case 'dns':
            form.service_category = 'microsoft';
            form.port = 53;
            break;
        case 'proxmox_api':
            form.service_category = 'virtualization';
            form.port = 8006;
            break;
        case 'hardware_sensor':
            form.service_category = 'hardware';
            form.port = 161;
            break;
        case 'tcp_service':
            form.port = 1433;
            break;
        case 'http':
            form.service_category = 'web';
            form.port = 443;
            break;
    }
}

function submitProbe() {
    if (editingProbe.value) {
        form.put(`/probes/${editingProbe.value.id}`, {
            preserveScroll: true,
            onSuccess: () => (showModal.value = false),
        });
    } else {
        form.post('/probes', {
            preserveScroll: true,
            onSuccess: () => (showModal.value = false),
        });
    }
}

function deleteProbe(p: ProbeRow) {
    if (!window.confirm(`ยืนยันการลบ Probe "${p.name}" ?`)) return;
    router.delete(`/probes/${p.id}`, { preserveScroll: true });
}

async function runSingleProbe(p: ProbeRow) {
    runningProbeId.value = p.id;
    try {
        await axios.post(`/probes/${p.id}/run`);
        router.reload({ only: ['probes', 'stats'] });
    } finally {
        runningProbeId.value = null;
    }
}

function runAllProbes() {
    router.post('/probes/run-all', {}, { preserveScroll: true });
}

function probeIcon(type: ProbeRow['probe_type']) {
    switch (type) {
        case 'ssl_cert':
            return Lock;
        case 'hardware_sensor':
            return Thermometer;
        case 'proxmox_api':
            return Cpu;
        case 'tcp_service':
            return Database;
        case 'http':
            return Globe;
        default:
            return Server;
    }
}
</script>

<template>
    <Head title="Application, Hardware & SSL Probes" />

    <AppLayout title="ตรวจสอบแอปพลิเคชัน, ฮาร์ดแวร์เซนเซอร์ และใบรับรอง SSL (Enterprise Probes)">
        <div class="space-y-5">
            <!-- Top KPI Strip -->
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                <div class="bg-[#111827] border border-slate-800 rounded-xl p-4 flex items-center justify-between">
                    <div>
                        <div class="text-xs text-slate-400">Probes ทั้งหมด</div>
                        <div class="text-2xl font-bold text-slate-100 mt-1">{{ stats.total }}</div>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-blue-500/15 border border-blue-500/30 flex items-center justify-center text-blue-400">
                        <Activity class="w-5 h-5" />
                    </div>
                </div>

                <div class="bg-[#111827] border border-slate-800 rounded-xl p-4 flex items-center justify-between">
                    <div>
                        <div class="text-xs text-slate-400">บริการปกติ (Healthy)</div>
                        <div class="text-2xl font-bold text-emerald-400 mt-1">{{ stats.up }}</div>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-emerald-500/15 border border-emerald-500/30 flex items-center justify-center text-emerald-400">
                        <CheckCircle2 class="w-5 h-5" />
                    </div>
                </div>

                <div class="bg-[#111827] border border-slate-800 rounded-xl p-4 flex items-center justify-between">
                    <div>
                        <div class="text-xs text-slate-400">ผิดปกติ / วิกฤต</div>
                        <div class="text-2xl font-bold mt-1" :class="stats.critical > 0 ? 'text-rose-400' : 'text-amber-400'">
                            {{ stats.critical }} <span class="text-sm font-normal text-amber-300">/ {{ stats.warning }} warn</span>
                        </div>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-rose-500/15 border border-rose-500/30 flex items-center justify-center text-rose-400">
                        <ShieldAlert class="w-5 h-5" />
                    </div>
                </div>

                <div class="bg-[#111827] border border-slate-800 rounded-xl p-4 flex items-center justify-between">
                    <div>
                        <div class="text-xs text-slate-400">ใบรับรอง SSL ใกล้หมดอายุ</div>
                        <div class="text-2xl font-bold mt-1" :class="stats.expiring_ssl > 0 ? 'text-amber-400' : 'text-slate-100'">
                            {{ stats.expiring_ssl }}
                        </div>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-amber-500/15 border border-amber-500/30 flex items-center justify-center text-amber-400">
                        <Lock class="w-5 h-5" />
                    </div>
                </div>
            </div>

            <!-- Category Tabs & Actions -->
            <div class="bg-[#111827] border border-slate-800 rounded-xl p-3 flex flex-wrap items-center justify-between gap-3 text-xs">
                <div class="flex flex-wrap items-center gap-1.5">
                    <button
                        v-for="cat in categories"
                        :key="cat.key"
                        type="button"
                        class="px-3 py-1.5 rounded-lg font-medium transition"
                        :class="
                            activeCategory === cat.key
                                ? 'bg-blue-500/20 text-blue-300 border border-blue-500/40'
                                : 'text-slate-400 hover:text-slate-200 hover:bg-slate-800/60 border border-transparent'
                        "
                        @click="switchCategory(cat.key)"
                    >
                        {{ cat.label }}
                    </button>
                </div>

                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-200 font-medium transition"
                        @click="runAllProbes"
                    >
                        <RefreshCw class="w-3.5 h-3.5 text-emerald-400" />
                        <span>สแกนทุก Probe ทันที</span>
                    </button>

                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-semibold transition"
                        @click="openCreateModal"
                    >
                        <Plus class="w-4 h-4" />
                        <span>เพิ่ม Probe ใหม่</span>
                    </button>
                </div>
            </div>

            <!-- Probes Table -->
            <div class="bg-[#111827] border border-slate-800 rounded-xl overflow-hidden shadow-lg">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="border-b border-slate-800 bg-slate-900/80 text-[11px] uppercase tracking-wider text-slate-400">
                                <th class="py-3 px-4">สถานะ</th>
                                <th class="py-3 px-4">ชื่อบริการ / Probe</th>
                                <th class="py-3 px-4">เป้าหมาย (Target : Port)</th>
                                <th class="py-3 px-4">รายละเอียดผลการตรวจ / วันหมดอายุ SSL</th>
                                <th class="py-3 px-4">Latency</th>
                                <th class="py-3 px-4 text-right">จัดการ</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800/80">
                            <tr v-for="probe in probes" :key="probe.id" class="hover:bg-slate-800/40 transition">
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <span
                                        class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold uppercase border"
                                        :class="{
                                            'bg-emerald-500/10 text-emerald-300 border-emerald-500/30': probe.status === 'up',
                                            'bg-amber-500/15 text-amber-300 border-amber-500/40': probe.status === 'warning',
                                            'bg-rose-500/15 text-rose-300 border-rose-500/40': probe.status === 'critical',
                                            'bg-slate-800 text-slate-400 border-slate-700': probe.status === 'unknown',
                                        }"
                                    >
                                        {{ probe.status }}
                                    </span>
                                </td>

                                <td class="py-3 px-4">
                                    <div class="flex items-center gap-2.5">
                                        <div class="w-8 h-8 rounded-lg bg-slate-900 border border-slate-700 flex items-center justify-center text-sky-400 shrink-0">
                                            <component :is="probeIcon(probe.probe_type)" class="w-4 h-4" />
                                        </div>
                                        <div>
                                            <div class="font-semibold text-slate-100">{{ probe.name }}</div>
                                            <div class="text-[10px] font-mono uppercase text-slate-400">
                                                {{ probe.probe_type }}
                                                <span v-if="probe.device_name" class="text-slate-500">· {{ probe.device_name }}</span>
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                <td class="py-3 px-4 font-mono text-slate-200 whitespace-nowrap">
                                    {{ probe.target }}<span v-if="probe.port" class="text-slate-500">:{{ probe.port }}</span>
                                </td>

                                <td class="py-3 px-4">
                                    <div class="text-slate-200">{{ probe.last_message || 'รอการสแกนรอบถัดไป' }}</div>
                                    <div v-if="probe.probe_type === 'ssl_cert' && probe.ssl_days_remaining !== null" class="mt-1 flex items-center gap-2 text-[11px] font-mono">
                                        <span
                                            class="px-2 py-0.5 rounded border"
                                            :class="
                                                probe.ssl_days_remaining <= probe.critical_days_before_expiry
                                                    ? 'bg-rose-500/15 text-rose-300 border-rose-500/40'
                                                    : probe.ssl_days_remaining <= probe.warn_days_before_expiry
                                                      ? 'bg-amber-500/15 text-amber-300 border-amber-500/40'
                                                      : 'bg-emerald-500/10 text-emerald-300 border-emerald-500/30'
                                            "
                                        >
                                            เหลือ {{ probe.ssl_days_remaining }} วัน
                                        </span>
                                        <span v-if="probe.ssl_expires_at" class="text-slate-400">หมดอายุ {{ probe.ssl_expires_at }}</span>
                                    </div>
                                </td>

                                <td class="py-3 px-4 font-mono text-slate-300 whitespace-nowrap">
                                    {{ probe.latency_ms !== null ? `${probe.latency_ms.toFixed(1)} ms` : '—' }}
                                </td>

                                <td class="py-3 px-4 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1">
                                        <button
                                            type="button"
                                            title="ทดสอบทันที"
                                            :disabled="runningProbeId === probe.id"
                                            class="p-1.5 rounded-lg text-slate-400 hover:text-emerald-400 hover:bg-slate-800 transition"
                                            @click="runSingleProbe(probe)"
                                        >
                                            <Loader2 v-if="runningProbeId === probe.id" class="w-4 h-4 animate-spin text-emerald-400" />
                                            <Play v-else class="w-4 h-4" />
                                        </button>
                                        <button
                                            type="button"
                                            title="แก้ไข"
                                            class="p-1.5 rounded-lg text-slate-400 hover:text-blue-400 hover:bg-slate-800 transition"
                                            @click="openEditModal(probe)"
                                        >
                                            <Edit3 class="w-4 h-4" />
                                        </button>
                                        <button
                                            type="button"
                                            title="ลบ"
                                            class="p-1.5 rounded-lg text-slate-400 hover:text-rose-400 hover:bg-slate-800 transition"
                                            @click="deleteProbe(probe)"
                                        >
                                            <Trash2 class="w-4 h-4" />
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <tr v-if="probes.length === 0">
                                <td colspan="6" class="py-10 text-center text-slate-500">
                                    ไม่พบรายการ Probe ในหมวดหมู่นี้
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Add / Edit Probe Modal -->
        <div
            v-if="showModal"
            class="fixed inset-0 z-50 bg-black/70 backdrop-blur-sm flex items-center justify-center p-4 overflow-y-auto"
            @click.self="showModal = false"
        >
            <div class="w-full max-w-xl bg-[#111827] border border-slate-700 rounded-2xl shadow-2xl overflow-hidden my-8">
                <div class="px-6 py-4 bg-slate-900 border-b border-slate-800 flex items-center justify-between">
                    <h2 class="text-sm font-bold text-slate-100">
                        {{ editingProbe ? `แก้ไข Probe: ${editingProbe.name}` : 'เพิ่ม Application / Sensor / SSL Probe' }}
                    </h2>
                    <button type="button" class="text-slate-400 hover:text-white" @click="showModal = false">
                        <X class="w-4 h-4" />
                    </button>
                </div>

                <form class="p-6 space-y-4 text-xs" @submit.prevent="submitProbe">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="sm:col-span-2">
                            <label class="block text-slate-300 font-medium mb-1">ชื่อรายการตรวจสอบ *</label>
                            <input
                                v-model="form.name"
                                type="text"
                                required
                                placeholder="เช่น SSL portal.company.co.th หรือ SQL Server ERP"
                                class="w-full px-3 py-2 rounded-lg bg-slate-950 border border-slate-800 text-slate-100"
                            />
                        </div>

                        <div>
                            <label class="block text-slate-300 font-medium mb-1">ชนิด Probe *</label>
                            <select
                                v-model="form.probe_type"
                                class="w-full px-3 py-2 rounded-lg bg-slate-950 border border-slate-800 text-slate-100"
                                @change="onProbeTypeChange"
                            >
                                <option value="ssl_cert">SSL Certificate Expiry (X.509)</option>
                                <option value="tcp_service">TCP Service (AD 389 / SQL 1433 / IIS)</option>
                                <option value="dns">DNS Resolver Probe (Port 53)</option>
                                <option value="http">HTTP / HTTPS Endpoint</option>
                                <option value="proxmox_api">Proxmox VE Node API (8006)</option>
                                <option value="hardware_sensor">Hardware Sensor (iDRAC Temp/PSU/Fan)</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-slate-300 font-medium mb-1">หมวดหมู่แสดงผล *</label>
                            <select
                                v-model="form.service_category"
                                class="w-full px-3 py-2 rounded-lg bg-slate-950 border border-slate-800 text-slate-100"
                            >
                                <option value="ssl">ใบรับรอง SSL</option>
                                <option value="microsoft">Microsoft / AD / DNS</option>
                                <option value="database">Database (SQL / Postgres)</option>
                                <option value="virtualization">Proxmox / Hypervisor</option>
                                <option value="hardware">Hardware Sensors (iDRAC)</option>
                                <option value="web">Web / Application</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-slate-300 font-medium mb-1">Target Host / Domain / IP *</label>
                            <input
                                v-model="form.target"
                                type="text"
                                required
                                placeholder="เช่น 10.0.1.10 หรือ portal.hq.local"
                                class="w-full px-3 py-2 rounded-lg bg-slate-950 border border-slate-800 font-mono text-slate-100"
                            />
                        </div>

                        <div>
                            <label class="block text-slate-300 font-medium mb-1">Port</label>
                            <input
                                v-model.number="form.port"
                                type="number"
                                min="1"
                                max="65535"
                                class="w-full px-3 py-2 rounded-lg bg-slate-950 border border-slate-800 font-mono text-slate-100"
                            />
                        </div>

                        <div class="sm:col-span-2">
                            <label class="block text-slate-300 font-medium mb-1">ผูกกับอุปกรณ์บนแผนผัง (ถ้ามี)</label>
                            <select
                                v-model="form.device_id"
                                class="w-full px-3 py-2 rounded-lg bg-slate-950 border border-slate-800 text-slate-100"
                            >
                                <option value="">— ไม่ผูกกับอุปกรณ์เฉพาะเจาะจง —</option>
                                <option v-for="d in devices" :key="d.id" :value="d.id">
                                    {{ d.name }} ({{ d.ip_address || d.device_type }})
                                </option>
                            </select>
                        </div>
                    </div>

                    <!-- Conditional SSL Thresholds -->
                    <div v-if="form.probe_type === 'ssl_cert'" class="grid grid-cols-2 gap-3 p-3 rounded-xl bg-slate-950 border border-slate-800">
                        <div>
                            <label class="block text-slate-400 mb-1">แจ้ง Warning ก่อนหมดอายุ (วัน)</label>
                            <input
                                v-model.number="form.warn_days_before_expiry"
                                type="number"
                                min="1"
                                class="w-full px-3 py-1.5 rounded-lg bg-slate-900 border border-slate-700 font-mono text-slate-100"
                            />
                        </div>
                        <div>
                            <label class="block text-slate-400 mb-1">แจ้ง Critical ก่อนหมดอายุ (วัน)</label>
                            <input
                                v-model.number="form.critical_days_before_expiry"
                                type="number"
                                min="1"
                                class="w-full px-3 py-1.5 rounded-lg bg-slate-900 border border-slate-700 font-mono text-slate-100"
                            />
                        </div>
                    </div>

                    <!-- Conditional Proxmox API Token -->
                    <div v-if="form.probe_type === 'proxmox_api'" class="grid grid-cols-1 sm:grid-cols-2 gap-3 p-3 rounded-xl bg-slate-950 border border-slate-800">
                        <div>
                            <label class="block text-slate-400 mb-1">PVE API Token ID (`user@pam!netra`)</label>
                            <input
                                v-model="form.api_token_id"
                                type="text"
                                class="w-full px-3 py-1.5 rounded-lg bg-slate-900 border border-slate-700 font-mono text-slate-100"
                            />
                        </div>
                        <div>
                            <label class="block text-slate-400 mb-1">Token Secret (เข้ารหัส AES-256)</label>
                            <input
                                v-model="form.api_token_secret"
                                type="password"
                                :placeholder="editingProbe?.has_secret_config ? '•••••• (เว้นว่างหากใช้ค่าเดิม)' : ''"
                                class="w-full px-3 py-1.5 rounded-lg bg-slate-900 border border-slate-700 font-mono text-slate-100"
                            />
                        </div>
                    </div>

                    <!-- Conditional Hardware Sensor SNMP Community -->
                    <div v-if="form.probe_type === 'hardware_sensor'" class="p-3 rounded-xl bg-slate-950 border border-slate-800">
                        <label class="block text-slate-400 mb-1">SNMP Read-Only Community</label>
                        <input
                            v-model="form.snmp_community"
                            type="password"
                            :placeholder="editingProbe?.has_secret_config ? '•••••• (เว้นว่างหากใช้ค่าเดิม)' : 'public'"
                            class="w-full px-3 py-1.5 rounded-lg bg-slate-900 border border-slate-700 font-mono text-slate-100"
                        />
                    </div>

                    <div class="flex items-center justify-between pt-3 border-t border-slate-800">
                        <label class="inline-flex items-center gap-2 text-slate-300 cursor-pointer">
                            <input v-model="form.is_active" type="checkbox" class="rounded bg-slate-900 border-slate-700 text-emerald-500" />
                            <span>เปิดตรวจสอบอัตโนมัติทุก 5 นาที</span>
                        </label>

                        <div class="flex items-center gap-2">
                            <button type="button" class="px-4 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300" @click="showModal = false">
                                ยกเลิก
                            </button>
                            <button type="submit" :disabled="form.processing" class="px-5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-semibold">
                                {{ editingProbe ? 'บันทึกการแก้ไข' : 'เพิ่ม Probe' }}
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
