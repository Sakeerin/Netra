<script setup lang="ts">
import { computed, ref } from 'vue';
import type { TopologyFilterState, TopologyNodePayload } from '@/types/topology';
import {
    Expand,
    ImageDown,
    LayoutGrid,
    Loader2,
    Maximize2,
    Minus,
    Plus,
    Save,
    Search,
} from 'lucide-vue-next';

const props = defineProps<{
    filters: TopologyFilterState;
    activeView: 'diagram' | 'audit';
    zoomPercent: number;
    isLayouting: boolean;
    isSavingLayout: boolean;
    isExportingPng: boolean;
    hasUnsavedLayout: boolean;
    searchableNodes: TopologyNodePayload[];
}>();

const emit = defineEmits<{
    (e: 'update:filters', value: TopologyFilterState): void;
    (e: 'update:activeView', value: 'diagram' | 'audit'): void;
    (e: 'focus-node', deviceId: number): void;
    (e: 'zoom-in'): void;
    (e: 'zoom-out'): void;
    (e: 'fit-view'): void;
    (e: 'auto-layout'): void;
    (e: 'save-layout'): void;
    (e: 'export-png'): void;
    (e: 'toggle-fullscreen'): void;
}>();

const showSuggestions = ref(false);

function patchFilter<K extends keyof TopologyFilterState>(key: K, val: TopologyFilterState[K]) {
    emit('update:filters', {
        ...props.filters,
        [key]: val,
    });
}

const matchingNodes = computed(() => {
    const q = props.filters.search.trim().toLowerCase();
    if (!q) return [];
    return props.searchableNodes
        .filter((n) => {
            const hay = `${n.name} ${n.ip_address ?? ''} ${n.vendor ?? ''} ${n.model ?? ''}`.toLowerCase();
            return hay.includes(q);
        })
        .slice(0, 6);
});

function selectSuggestion(node: TopologyNodePayload) {
    patchFilter('search', node.name);
    showSuggestions.value = false;
    emit('focus-node', node.device_id);
}

function handleSearchEnter() {
    if (matchingNodes.value.length > 0) {
        selectSuggestion(matchingNodes.value[0]);
    }
}

function handleSearchBlur() {
    window.setTimeout(() => {
        showSuggestions.value = false;
    }, 150);
}
</script>

<template>
    <div class="px-3.5 py-2.5 bg-[#0E131F] border-b border-slate-800/90 flex flex-wrap items-center justify-between gap-3 text-xs">
        <!-- Left: Search + 5 NOC Filter Checkboxes + Dual View Switcher -->
        <div class="flex flex-wrap items-center gap-3">
            <!-- Search Input with Jump-to-Node -->
            <div class="relative w-52">
                <Search class="w-3.5 h-3.5 text-slate-500 absolute left-2.5 top-1/2 -translate-y-1/2" />
                <input
                    :value="filters.search"
                    type="text"
                    placeholder="ค้นหาอุปกรณ์ / IP..."
                    class="w-full pl-8 pr-6 py-1.5 rounded-lg bg-slate-950 border border-slate-800 text-xs text-slate-100 placeholder-slate-500 focus:outline-none focus:border-blue-500"
                    @focus="showSuggestions = true"
                    @blur="handleSearchBlur"
                    @input="patchFilter('search', ($event.target as HTMLInputElement).value); showSuggestions = true"
                    @keydown.enter.prevent="handleSearchEnter"
                />
                <button
                    v-if="filters.search"
                    type="button"
                    class="absolute right-2 top-1/2 -translate-y-1/2 text-slate-500 hover:text-slate-200 text-xs"
                    @click="patchFilter('search', '')"
                >
                    ×
                </button>

                <!-- Search Autocomplete Dropdown -->
                <div
                    v-if="showSuggestions && matchingNodes.length > 0"
                    class="absolute left-0 right-0 mt-1 bg-[#111827] border border-slate-700 rounded-lg shadow-2xl z-30 overflow-hidden divide-y divide-slate-800"
                >
                    <button
                        v-for="item in matchingNodes"
                        :key="item.device_id"
                        type="button"
                        class="w-full px-3 py-2 text-left hover:bg-slate-800 flex items-center justify-between gap-2 text-[11px]"
                        @mousedown.prevent="selectSuggestion(item)"
                    >
                        <span class="font-semibold text-slate-100 truncate">{{ item.name }}</span>
                        <span class="font-mono text-slate-400 shrink-0">{{ item.ip_address || 'LLDP' }}</span>
                    </button>
                </div>
            </div>

            <!-- 5 NOC Toggle Checkboxes -->
            <label class="inline-flex items-center gap-1.5 text-[11px] text-slate-300 cursor-pointer select-none">
                <input
                    :checked="filters.showEndpoints"
                    type="checkbox"
                    class="rounded bg-slate-900 border-slate-700 text-blue-500 focus:ring-0"
                    @change="patchFilter('showEndpoints', ($event.target as HTMLInputElement).checked)"
                />
                <span>เซิร์ฟเวอร์/อุปกรณ์ปลายทาง</span>
            </label>

            <label class="inline-flex items-center gap-1.5 text-[11px] text-slate-300 cursor-pointer select-none">
                <input
                    :checked="filters.showExternalLldp"
                    type="checkbox"
                    class="rounded bg-slate-900 border-slate-700 text-blue-500 focus:ring-0"
                    @change="patchFilter('showExternalLldp', ($event.target as HTMLInputElement).checked)"
                />
                <span>อุปกรณ์นอกระบบ (LLDP)</span>
            </label>

            <label class="inline-flex items-center gap-1.5 text-[11px] text-slate-300 cursor-pointer select-none">
                <input
                    :checked="filters.showPortLabels"
                    type="checkbox"
                    class="rounded bg-slate-900 border-slate-700 text-blue-500 focus:ring-0"
                    @change="patchFilter('showPortLabels', ($event.target as HTMLInputElement).checked)"
                />
                <span>ชื่อพอร์ต</span>
            </label>

            <label class="inline-flex items-center gap-1.5 text-[11px] text-slate-300 cursor-pointer select-none">
                <input
                    :checked="filters.showTrafficFlow"
                    type="checkbox"
                    class="rounded bg-slate-900 border-slate-700 text-blue-500 focus:ring-0"
                    @change="patchFilter('showTrafficFlow', ($event.target as HTMLInputElement).checked)"
                />
                <span>แสดง traffic ไหล</span>
            </label>

            <label class="inline-flex items-center gap-1.5 text-[11px] text-slate-300 cursor-pointer select-none">
                <input
                    :checked="filters.groupApAndPhones"
                    type="checkbox"
                    class="rounded bg-slate-900 border-slate-700 text-blue-500 focus:ring-0"
                    @change="patchFilter('groupApAndPhones', ($event.target as HTMLInputElement).checked)"
                />
                <span>รวม IP Phone/AP เป็นกลุ่ม</span>
            </label>

            <!-- Dual View Switcher -->
            <div class="inline-flex rounded-lg bg-slate-950 p-0.5 border border-slate-800">
                <button
                    type="button"
                    class="px-3 py-1 rounded-md text-[11px] font-semibold transition"
                    :class="activeView === 'diagram' ? 'bg-slate-100 text-slate-950 shadow-sm' : 'text-slate-400 hover:text-slate-200'"
                    @click="emit('update:activeView', 'diagram')"
                >
                    แผนผัง
                </button>
                <button
                    type="button"
                    class="px-3 py-1 rounded-md text-[11px] font-semibold transition"
                    :class="activeView === 'audit' ? 'bg-slate-100 text-slate-950 shadow-sm' : 'text-slate-400 hover:text-slate-200'"
                    @click="emit('update:activeView', 'audit')"
                >
                    รายการสาย (ตรวจสอบ)
                </button>
            </div>
        </div>

        <!-- Right: Canvas Controls (Zoom, Fit, ELK Auto-Layout, Save Shared Layout, Export PNG) -->
        <div v-if="activeView === 'diagram'" class="flex flex-wrap items-center gap-1.5">
            <div class="inline-flex items-center rounded-lg bg-slate-950 border border-slate-800 text-[11px]">
                <button
                    type="button"
                    title="ซูมออก"
                    class="px-2 py-1 text-slate-400 hover:text-white transition"
                    @click="emit('zoom-out')"
                >
                    <Minus class="w-3.5 h-3.5" />
                </button>
                <span class="px-2 font-mono text-slate-300 min-w-[46px] text-center">
                    {{ zoomPercent }}%
                </span>
                <button
                    type="button"
                    title="ซูมเข้า"
                    class="px-2 py-1 text-slate-400 hover:text-white transition"
                    @click="emit('zoom-in')"
                >
                    <Plus class="w-3.5 h-3.5" />
                </button>
            </div>

            <button
                type="button"
                class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 border border-slate-800 text-[11px] text-slate-200 transition"
                @click="emit('fit-view')"
            >
                <Maximize2 class="w-3.5 h-3.5 text-slate-400" />
                <span>พอดีจอ</span>
            </button>

            <button
                type="button"
                :disabled="isLayouting"
                class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 border border-slate-800 text-[11px] text-slate-200 transition disabled:opacity-50"
                @click="emit('auto-layout')"
            >
                <Loader2 v-if="isLayouting" class="w-3.5 h-3.5 animate-spin text-emerald-400" />
                <LayoutGrid v-else class="w-3.5 h-3.5 text-emerald-400" />
                <span>จัดเรียงใหม่</span>
            </button>

            <button
                type="button"
                :disabled="isSavingLayout"
                class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border text-[11px] font-medium transition disabled:opacity-50"
                :class="
                    hasUnsavedLayout
                        ? 'bg-emerald-600 hover:bg-emerald-500 border-emerald-500 text-white shadow-sm shadow-emerald-500/20'
                        : 'bg-slate-900 hover:bg-slate-800 border-slate-800 text-slate-200'
                "
                @click="emit('save-layout')"
            >
                <Loader2 v-if="isSavingLayout" class="w-3.5 h-3.5 animate-spin" />
                <Save v-else class="w-3.5 h-3.5" />
                <span>บันทึกตำแหน่ง</span>
            </button>

            <button
                type="button"
                :disabled="isExportingPng"
                class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 border border-slate-800 text-[11px] text-slate-200 transition disabled:opacity-50"
                @click="emit('export-png')"
            >
                <Loader2 v-if="isExportingPng" class="w-3.5 h-3.5 animate-spin text-sky-400" />
                <ImageDown v-else class="w-3.5 h-3.5 text-sky-400" />
                <span>PNG</span>
            </button>

            <button
                type="button"
                title="เต็มหน้าจอ"
                class="p-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 border border-slate-800 text-slate-300 hover:text-white transition"
                @click="emit('toggle-fullscreen')"
            >
                <Expand class="w-3.5 h-3.5" />
            </button>
        </div>
    </div>
</template>
