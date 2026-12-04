<script setup lang="ts">
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    Bell,
    CheckCircle2,
    Copy,
    Edit3,
    Loader2,
    Lock,
    MessageSquare,
    Plus,
    Send,
    ShieldCheck,
    Trash2,
    X,
    XCircle,
} from 'lucide-vue-next';

interface ChannelItem {
    id: number;
    name: string;
    driver: 'line_messaging' | 'webhook';
    has_access_token: boolean;
    has_channel_secret: boolean;
    target_ids: string[];
    webhook_url: string;
    severities: string[];
    notify_on_resolved: boolean;
    cooldown_minutes: number;
    quiet_hours_start: string;
    quiet_hours_end: string;
    bypass_quiet_for_critical: boolean;
    is_active: boolean;
}

interface DiscoveredTarget {
    target_id: string;
    source_type: string;
    discovered_at: string;
}

const props = defineProps<{
    channels: ChannelItem[];
    quotaStats: {
        month_label: string;
        sent_count: number;
        saved_by_guard_count: number;
        failed_count: number;
    };
    discoveredTargets: DiscoveredTarget[];
    lineWebhookUrl: string;
}>();

const showModal = ref(false);
const editingChannel = ref<ChannelItem | null>(null);
const testingChannelId = ref<number | null>(null);
const testFeedback = ref<{ ok: boolean; message: string } | null>(null);

const form = useForm({
    name: 'NOC IT Group (LINE)',
    driver: 'line_messaging' as 'line_messaging' | 'webhook',
    channel_access_token: '',
    channel_secret: '',
    target_ids_text: '',
    webhook_url: '',
    severities: ['critical', 'warning'] as string[],
    notify_on_resolved: true,
    cooldown_minutes: 15,
    quiet_hours_start: '22:00',
    quiet_hours_end: '07:00',
    bypass_quiet_for_critical: true,
    is_active: true,
});

function openCreateModal(prefillTargetId?: string) {
    editingChannel.value = null;
    form.reset();
    form.clearErrors();
    form.name = 'NOC IT Group (LINE)';
    form.driver = 'line_messaging';
    form.severities = ['critical', 'warning'];
    form.cooldown_minutes = 15;
    form.notify_on_resolved = true;
    form.bypass_quiet_for_critical = true;
    form.is_active = true;
    if (prefillTargetId) {
        form.target_ids_text = prefillTargetId;
    }
    showModal.value = true;
}

function openEditModal(ch: ChannelItem) {
    editingChannel.value = ch;
    form.clearErrors();
    form.name = ch.name;
    form.driver = ch.driver;
    form.channel_access_token = '';
    form.channel_secret = '';
    form.target_ids_text = ch.target_ids.join('\n');
    form.webhook_url = ch.webhook_url || '';
    form.severities = [...ch.severities];
    form.notify_on_resolved = ch.notify_on_resolved;
    form.cooldown_minutes = ch.cooldown_minutes;
    form.quiet_hours_start = ch.quiet_hours_start || '';
    form.quiet_hours_end = ch.quiet_hours_end || '';
    form.bypass_quiet_for_critical = ch.bypass_quiet_for_critical;
    form.is_active = ch.is_active;
    showModal.value = true;
}

function submitChannel() {
    if (editingChannel.value) {
        form.put(`/settings/notifications/${editingChannel.value.id}`, {
            preserveScroll: true,
            onSuccess: () => (showModal.value = false),
        });
    } else {
        form.post('/settings/notifications', {
            preserveScroll: true,
            onSuccess: () => (showModal.value = false),
        });
    }
}

function deleteChannel(ch: ChannelItem) {
    if (!window.confirm(`ยืนยันการลบช่องทางแจ้งเตือน "${ch.name}" ?`)) return;
    router.delete(`/settings/notifications/${ch.id}`, { preserveScroll: true });
}

async function sendTestFlex(ch: ChannelItem) {
    testingChannelId.value = ch.id;
    testFeedback.value = null;
    try {
        const { data } = await axios.post(`/settings/notifications/${ch.id}/test`);
        testFeedback.value = { ok: Boolean(data.ok), message: data.message };
    } catch (err: unknown) {
        const msg = axios.isAxiosError(err)
            ? (err.response?.data?.message ?? err.message)
            : 'เกิดข้อผิดพลาดในการส่งข้อความทดสอบ';
        testFeedback.value = { ok: false, message: msg };
    } finally {
        testingChannelId.value = null;
    }
}

function appendTargetIdToForm(targetId: string) {
    const lines = form.target_ids_text
        .split(/[\r\n,]+/)
        .map((s) => s.trim())
        .filter(Boolean);
    if (!lines.includes(targetId)) {
        lines.push(targetId);
    }
    form.target_ids_text = lines.join('\n');
}

function copyWebhookUrl() {
    navigator.clipboard?.writeText(props.lineWebhookUrl);
    testFeedback.value = { ok: true, message: 'คัดลอก LINE Webhook URL แล้ว' };
}
</script>

<template>
    <Head title="ตั้งค่าช่องทางแจ้งเตือน (LINE Messaging API)" />

    <AppLayout title="ตั้งค่าช่องทางแจ้งเตือน (LINE Messaging API &amp; Anti-Storm Guard)">
        <div class="space-y-6">
            <!-- Monthly LINE Push Quota & Anti-Spam Guard KPIs -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="bg-[#111827] border border-slate-800 rounded-xl p-4 flex items-center justify-between">
                    <div>
                        <div class="text-xs text-slate-400">ข้อความ LINE Push ที่ส่งเดือนนี้ ({{ quotaStats.month_label }})</div>
                        <div class="text-2xl font-bold text-emerald-400 mt-1">{{ quotaStats.sent_count }}</div>
                        <div class="text-[11px] text-slate-500 mt-0.5">นับเฉพาะ Push ที่ส่งสำเร็จ (Reply ไม่เสียโควตา)</div>
                    </div>
                    <div class="w-11 h-11 rounded-xl bg-emerald-500/15 border border-emerald-500/30 flex items-center justify-center text-emerald-400">
                        <MessageSquare class="w-5 h-5" />
                    </div>
                </div>

                <div class="bg-[#111827] border border-slate-800 rounded-xl p-4 flex items-center justify-between">
                    <div>
                        <div class="text-xs text-slate-400">ประหยัดโควตาด้วย Cooldown &amp; Quiet Hours</div>
                        <div class="text-2xl font-bold text-cyan-400 mt-1">{{ quotaStats.saved_by_guard_count }}</div>
                        <div class="text-[11px] text-slate-500 mt-0.5">ป้องกันสแปมกลุ่ม NOC เมื่อเกิดเหตุซ้ำ</div>
                    </div>
                    <div class="w-11 h-11 rounded-xl bg-cyan-500/15 border border-cyan-500/30 flex items-center justify-center text-cyan-400">
                        <ShieldCheck class="w-5 h-5" />
                    </div>
                </div>

                <div class="bg-[#111827] border border-slate-800 rounded-xl p-4 flex items-center justify-between">
                    <div>
                        <div class="text-xs text-slate-400">ส่งไม่สำเร็จเดือนนี้ (Failed)</div>
                        <div class="text-2xl font-bold mt-1" :class="quotaStats.failed_count > 0 ? 'text-rose-400' : 'text-slate-200'">
                            {{ quotaStats.failed_count }}
                        </div>
                        <div class="text-[11px] text-slate-500 mt-0.5">พร้อมระบบ `X-Line-Retry-Key` ป้องกันส่งเบิ้ล</div>
                    </div>
                    <div class="w-11 h-11 rounded-xl bg-slate-800 border border-slate-700 flex items-center justify-center text-slate-300">
                        <Bell class="w-5 h-5" />
                    </div>
                </div>
            </div>

            <!-- Live Test Result Banner -->
            <div
                v-if="testFeedback"
                class="p-3.5 rounded-xl border text-xs flex items-center justify-between"
                :class="
                    testFeedback.ok
                        ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-200'
                        : 'bg-rose-500/10 border-rose-500/30 text-rose-200'
                "
            >
                <div class="flex items-center gap-2 font-medium">
                    <CheckCircle2 v-if="testFeedback.ok" class="w-4 h-4 text-emerald-400 shrink-0" />
                    <XCircle v-else class="w-4 h-4 text-rose-400 shrink-0" />
                    <span>{{ testFeedback.message }}</span>
                </div>
                <button type="button" class="text-slate-400 hover:text-white" @click="testFeedback = null">×</button>
            </div>

            <!-- LINE Webhook Target Discovery Helper Card -->
            <div class="bg-[#111827] border border-slate-800 rounded-xl p-5 space-y-3 text-xs">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-bold text-slate-100">
                            ระบบดึง LINE Group ID อัตโนมัติ (Webhook Target Discovery)
                        </h2>
                        <p class="text-slate-400 mt-0.5">
                            นำ URL ด้านล่างไปใส่ใน LINE Developers Console &gt; Messaging API &gt; Webhook URL แล้วเชิญบอทเข้ากลุ่ม NOC หรือพิมพ์ <code class="px-1.5 py-0.5 rounded bg-slate-900 text-emerald-400">/netra-id</code> ในกลุ่ม
                        </p>
                    </div>

                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-semibold transition"
                        @click="openCreateModal()"
                    >
                        <Plus class="w-4 h-4" />
                        <span>เพิ่มช่องทางแจ้งเตือน</span>
                    </button>
                </div>

                <div class="flex items-center gap-2">
                    <input
                        :value="lineWebhookUrl"
                        readonly
                        class="flex-1 px-3 py-2 rounded-lg bg-slate-950 border border-slate-800 font-mono text-slate-200"
                    />
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-200"
                        @click="copyWebhookUrl"
                    >
                        <Copy class="w-3.5 h-3.5" />
                        <span>คัดลอก</span>
                    </button>
                </div>

                <div v-if="discoveredTargets.length > 0" class="pt-2 space-y-2">
                    <div class="text-[11px] font-semibold text-emerald-400">
                        เป้าหมายที่ค้นพบล่าสุดจาก LINE Webhook:
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <div
                            v-for="dt in discoveredTargets"
                            :key="dt.target_id"
                            class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg bg-slate-900 border border-emerald-500/30"
                        >
                            <span class="uppercase text-[10px] font-mono px-1.5 py-0.5 rounded bg-emerald-500/15 text-emerald-300">
                                {{ dt.source_type }}
                            </span>
                            <span class="font-mono text-slate-200">{{ dt.target_id }}</span>
                            <button
                                type="button"
                                class="text-sky-400 hover:text-sky-300 font-semibold"
                                @click="openCreateModal(dt.target_id)"
                            >
                                + เลือกใช้
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Configured Channels List -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <div
                    v-for="ch in channels"
                    :key="ch.id"
                    class="bg-[#111827] border border-slate-800 rounded-xl p-5 flex flex-col justify-between gap-4"
                >
                    <div class="space-y-3">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <div class="flex items-center gap-2">
                                    <h3 class="text-sm font-bold text-slate-100">{{ ch.name }}</h3>
                                    <span
                                        class="px-2 py-0.5 rounded-full text-[10px] font-semibold border"
                                        :class="
                                            ch.is_active
                                                ? 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30'
                                                : 'bg-slate-800 text-slate-400 border-slate-700'
                                        "
                                    >
                                        {{ ch.is_active ? 'Active' : 'Paused' }}
                                    </span>
                                </div>
                                <div class="text-xs font-mono text-slate-400 mt-0.5 uppercase">
                                    Driver: {{ ch.driver }}
                                </div>
                            </div>

                            <div class="flex items-center gap-1">
                                <button
                                    type="button"
                                    class="p-1.5 rounded-lg text-slate-400 hover:text-blue-400 hover:bg-slate-800"
                                    @click="openEditModal(ch)"
                                >
                                    <Edit3 class="w-4 h-4" />
                                </button>
                                <button
                                    type="button"
                                    class="p-1.5 rounded-lg text-slate-400 hover:text-rose-400 hover:bg-slate-800"
                                    @click="deleteChannel(ch)"
                                >
                                    <Trash2 class="w-4 h-4" />
                                </button>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-2 text-xs bg-slate-950/80 border border-slate-800/80 rounded-lg p-3">
                            <div>
                                <span class="text-slate-400">เป้าหมาย (Targets):</span>
                                <div class="font-mono text-slate-200 mt-0.5 truncate">
                                    {{ ch.driver === 'line_messaging' ? `${ch.target_ids.length} Group/User IDs` : ch.webhook_url }}
                                </div>
                            </div>
                            <div>
                                <span class="text-slate-400">Cooldown / Resolved:</span>
                                <div class="font-mono text-slate-200 mt-0.5">
                                    {{ ch.cooldown_minutes }}m · {{ ch.notify_on_resolved ? 'แจ้งเมื่อหายล่ม' : 'เฉพาะตอนเกิดเหตุ' }}
                                </div>
                            </div>
                            <div>
                                <span class="text-slate-400">ระดับที่แจ้งเตือน:</span>
                                <div class="font-mono text-amber-300 mt-0.5 uppercase">
                                    {{ ch.severities.join(', ') }}
                                </div>
                            </div>
                            <div>
                                <span class="text-slate-400">Quiet Hours:</span>
                                <div class="font-mono text-slate-200 mt-0.5">
                                    {{ ch.quiet_hours_start && ch.quiet_hours_end ? `${ch.quiet_hours_start}–${ch.quiet_hours_end}` : 'ส่ง 24/7' }}
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-between pt-2 border-t border-slate-800/80 text-xs">
                        <span class="inline-flex items-center gap-1 text-slate-400">
                            <Lock class="w-3.5 h-3.5 text-emerald-400" />
                            <span>เข้ารหัส Token ด้วย AES-256</span>
                        </span>

                        <button
                            type="button"
                            :disabled="testingChannelId === ch.id"
                            class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-500 text-white font-semibold transition disabled:opacity-50"
                            @click="sendTestFlex(ch)"
                        >
                            <Loader2 v-if="testingChannelId === ch.id" class="w-3.5 h-3.5 animate-spin" />
                            <Send v-else class="w-3.5 h-3.5" />
                            <span>ส่งข้อความทดสอบ (Test LINE Flex)</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Add / Edit Channel Modal -->
        <div
            v-if="showModal"
            class="fixed inset-0 z-50 bg-black/70 backdrop-blur-sm flex items-center justify-center p-4 overflow-y-auto"
            @click.self="showModal = false"
        >
            <div class="w-full max-w-xl bg-[#111827] border border-slate-700 rounded-2xl shadow-2xl overflow-hidden my-8">
                <div class="px-6 py-4 bg-slate-900 border-b border-slate-800 flex items-center justify-between">
                    <h2 class="text-sm font-bold text-slate-100">
                        {{ editingChannel ? `แก้ไขช่องทาง: ${editingChannel.name}` : 'เพิ่มช่องทางแจ้งเตือน LINE / Webhook' }}
                    </h2>
                    <button type="button" class="text-slate-400 hover:text-white" @click="showModal = false">
                        <X class="w-4 h-4" />
                    </button>
                </div>

                <form class="p-6 space-y-4 text-xs" @submit.prevent="submitChannel">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-slate-300 font-medium mb-1">ชื่อช่องทาง *</label>
                            <input
                                v-model="form.name"
                                type="text"
                                required
                                class="w-full px-3 py-2 rounded-lg bg-slate-950 border border-slate-800 text-slate-100"
                            />
                        </div>

                        <div>
                            <label class="block text-slate-300 font-medium mb-1">ประเภท (Driver) *</label>
                            <select
                                v-model="form.driver"
                                class="w-full px-3 py-2 rounded-lg bg-slate-950 border border-slate-800 text-slate-100"
                            >
                                <option value="line_messaging">LINE Messaging API (Official Account)</option>
                                <option value="webhook">Generic HTTP Webhook (Slack / Teams / Discord)</option>
                            </select>
                        </div>
                    </div>

                    <template v-if="form.driver === 'line_messaging'">
                        <div>
                            <label class="block text-slate-300 font-medium mb-1">
                                Channel Access Token (Long-lived)
                                <span v-if="editingChannel?.has_access_token" class="text-emerald-400 ml-1">
                                    (บันทึกแล้ว — เว้นว่างหากใช้ค่าเดิม)
                                </span>
                            </label>
                            <input
                                v-model="form.channel_access_token"
                                type="password"
                                autocomplete="off"
                                placeholder="วาง Channel Access Token จาก LINE Developers Console"
                                class="w-full px-3 py-2 rounded-lg bg-slate-950 border border-slate-800 font-mono text-slate-100"
                            />
                        </div>

                        <div>
                            <label class="block text-slate-300 font-medium mb-1">
                                Channel Secret (สำหรับตรวจสอบ `X-Line-Signature` บน Webhook)
                            </label>
                            <input
                                v-model="form.channel_secret"
                                type="password"
                                autocomplete="off"
                                placeholder="วาง Channel Secret (เว้นว่างหากใช้ค่าเดิม)"
                                class="w-full px-3 py-2 rounded-lg bg-slate-950 border border-slate-800 font-mono text-slate-100"
                            />
                        </div>

                        <div>
                            <label class="block text-slate-300 font-medium mb-1">
                                LINE Target IDs (`groupId` หรือ `userId` — บรรทัดละ 1 รายการ)
                            </label>
                            <textarea
                                v-model="form.target_ids_text"
                                rows="3"
                                placeholder="C1234567890abcdef1234567890abcdef"
                                class="w-full px-3 py-2 rounded-lg bg-slate-950 border border-slate-800 font-mono text-slate-100"
                            ></textarea>

                            <div v-if="discoveredTargets.length > 0" class="flex flex-wrap gap-1.5 mt-1.5">
                                <button
                                    v-for="dt in discoveredTargets"
                                    :key="dt.target_id"
                                    type="button"
                                    class="px-2 py-0.5 rounded bg-emerald-500/15 text-emerald-300 border border-emerald-500/30 font-mono text-[10px]"
                                    @click="appendTargetIdToForm(dt.target_id)"
                                >
                                    + {{ dt.target_id }}
                                </button>
                            </div>
                        </div>
                    </template>

                    <div v-else>
                        <label class="block text-slate-300 font-medium mb-1">Webhook Endpoint URL *</label>
                        <input
                            v-model="form.webhook_url"
                            type="url"
                            placeholder="https://hooks.example.com/services/..."
                            class="w-full px-3 py-2 rounded-lg bg-slate-950 border border-slate-800 font-mono text-slate-100"
                        />
                    </div>

                    <!-- Routing, Cooldown & Quiet Hours -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-2 border-t border-slate-800">
                        <div>
                            <label class="block text-slate-400 mb-1">Cooldown (นาที)</label>
                            <input
                                v-model.number="form.cooldown_minutes"
                                type="number"
                                min="1"
                                max="1440"
                                class="w-full px-3 py-2 rounded-lg bg-slate-950 border border-slate-800 font-mono text-slate-100"
                            />
                        </div>
                        <div>
                            <label class="block text-slate-400 mb-1">Quiet Hours เริ่ม</label>
                            <input
                                v-model="form.quiet_hours_start"
                                type="time"
                                class="w-full px-3 py-2 rounded-lg bg-slate-950 border border-slate-800 font-mono text-slate-100"
                            />
                        </div>
                        <div>
                            <label class="block text-slate-400 mb-1">Quiet Hours สิ้นสุด</label>
                            <input
                                v-model="form.quiet_hours_end"
                                type="time"
                                class="w-full px-3 py-2 rounded-lg bg-slate-950 border border-slate-800 font-mono text-slate-100"
                            />
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-4 pt-1">
                        <label class="inline-flex items-center gap-2 text-slate-300 cursor-pointer">
                            <input v-model="form.severities" type="checkbox" value="critical" class="rounded bg-slate-900 border-slate-700 text-rose-500" />
                            <span>แจ้ง Critical</span>
                        </label>
                        <label class="inline-flex items-center gap-2 text-slate-300 cursor-pointer">
                            <input v-model="form.severities" type="checkbox" value="warning" class="rounded bg-slate-900 border-slate-700 text-amber-500" />
                            <span>แจ้ง Warning</span>
                        </label>
                        <label class="inline-flex items-center gap-2 text-slate-300 cursor-pointer">
                            <input v-model="form.notify_on_resolved" type="checkbox" class="rounded bg-slate-900 border-slate-700 text-emerald-500" />
                            <span>ส่งแจ้งเตือนเมื่อกลับมาปกติ (Resolved)</span>
                        </label>
                        <label class="inline-flex items-center gap-2 text-slate-300 cursor-pointer">
                            <input v-model="form.bypass_quiet_for_critical" type="checkbox" class="rounded bg-slate-900 border-slate-700 text-emerald-500" />
                            <span>ส่ง Critical ตลอด 24/7 (ข้าม Quiet Hours)</span>
                        </label>
                        <label class="inline-flex items-center gap-2 text-slate-300 cursor-pointer">
                            <input v-model="form.is_active" type="checkbox" class="rounded bg-slate-900 border-slate-700 text-emerald-500" />
                            <span>เปิดใช้งานช่องทางนี้</span>
                        </label>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-800">
                        <button
                            type="button"
                            class="px-4 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300"
                            @click="showModal = false"
                        >
                            ยกเลิก
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="px-5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-semibold"
                        >
                            {{ editingChannel ? 'บันทึกการแก้ไข' : 'เพิ่มช่องทางแจ้งเตือน' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
