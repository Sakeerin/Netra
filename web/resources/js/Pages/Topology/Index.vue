<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, triggerRef, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import axios from 'axios';
import { toPng } from 'html-to-image';
import { VueFlow, useVueFlow, type Edge, type Node } from '@vue-flow/core';
import { Background } from '@vue-flow/background';
import { MiniMap } from '@vue-flow/minimap';
import '@vue-flow/core/dist/style.css';
import '@vue-flow/core/dist/theme-default.css';
import '@vue-flow/minimap/dist/style.css';

import AppLayout from '@/Layouts/AppLayout.vue';
import DeviceNode from '@/Components/Topology/DeviceNode.vue';
import GroupClusterNode from '@/Components/Topology/GroupClusterNode.vue';
import TrafficEdge from '@/Components/Topology/TrafficEdge.vue';
import TopologyToolbar from '@/Components/Topology/TopologyToolbar.vue';
import TopologySummaryBar from '@/Components/Topology/TopologySummaryBar.vue';
import LinkAuditTable from '@/Components/Topology/LinkAuditTable.vue';
import DeviceDetailDrawer from '@/Components/Topology/DeviceDetailDrawer.vue';
import { useElkLayout } from '@/Components/Topology/useElkLayout';
import { useReverbTelemetry } from '@/Components/Topology/useReverbTelemetry';
import type {
    GroupClusterNodeData,
    TelemetryEventPayload,
    TopologyEdgeData,
    TopologyEdgePayload,
    TopologyFilterState,
    TopologyGraphPayload,
    TopologyNodeData,
    TopologyNodePayload,
} from '@/types/topology';

const props = defineProps<{
    initialTopology: TopologyGraphPayload;
    focusDeviceId: number | null;
    mapKey: string;
}>();

const topology = ref<TopologyGraphPayload>(props.initialTopology);
const activeView = ref<'diagram' | 'audit'>('diagram');
const auditInitialFilter = ref<string>('all');
const showUnplacedTray = ref(true);

const filters = ref<TopologyFilterState>({
    search: '',
    showEndpoints: true,
    showExternalLldp: true,
    showPortLabels: true,
    showTrafficFlow: true,
    groupApAndPhones: false,
});

// Track expanded clusters so user can click "แยกกลุ่ม" on a specific AP/Phone cluster
const expandedClusters = ref<Set<string>>(new Set());

// Session coordinates map (device_id or cluster_id -> { x, y }) so dragging persists smoothly
const coordsMap = ref<Map<string, { x: number; y: number }>>(new Map());
const hasUnsavedLayout = ref(false);
const isSavingLayout = ref(false);
const isExportingPng = ref(false);
const toastMessage = ref<string | null>(null);

const highlightedNodeId = ref<string | null>(null);
const selectedNode = ref<TopologyNodePayload | null>(null);
const selectedCluster = ref<GroupClusterNodeData | null>(null);
const selectedEdge = ref<TopologyEdgePayload | null>(null);

const canvasWrapperRef = ref<HTMLElement | null>(null);

const { fitView, zoomIn, zoomOut, setCenter, viewport, onNodeDragStop } = useVueFlow('netra-topology-flow');
const { isLayouting, computeLayeredPositions } = useElkLayout();

const flowNodes = shallowRef<Node[]>([]);
const flowEdges = shallowRef<Edge[]>([]);

const zoomPercent = computed(() => Math.round((viewport.value.zoom || 1) * 100));

const ENDPOINT_TYPES = new Set(['server', 'nas', 'hypervisor', 'idrac', 'ip_phone']);

// Seed coordsMap from saved DB positions
function syncSavedCoordinates(payload: TopologyGraphPayload) {
    for (const n of payload.nodes) {
        if (n.pos_x !== null && n.pos_y !== null && !coordsMap.value.has(n.id)) {
            coordsMap.value.set(n.id, { x: n.pos_x, y: n.pos_y });
        }
    }
}

syncSavedCoordinates(topology.value);

function rebuildVueFlowGraph() {
    const rawNodes = topology.value.nodes;
    const rawEdges = topology.value.edges;

    // 1. Apply visibility filters (Endpoints & External LLDP)
    const visibleDevices = rawNodes.filter((n) => {
        if (!filters.value.showExternalLldp && !n.is_managed) {
            return false;
        }
        if (!filters.value.showEndpoints && ENDPOINT_TYPES.has(n.device_type)) {
            return false;
        }
        return true;
    });

    const visibleIdSet = new Set(visibleDevices.map((n) => n.id));
    const nodeById = new Map(visibleDevices.map((n) => [n.id, n]));

    // 2. Optional AP / IP Phone Clustering per Parent Switch
    const clusteredMemberToClusterId = new Map<string, string>();
    const clusterDefinitions = new Map<string, GroupClusterNodeData>();

    if (filters.value.groupApAndPhones) {
        const candidates = new Map<string, { parentId: number; parentName: string; type: 'ap' | 'ip_phone'; members: TopologyNodePayload[] }>();

        for (const edge of rawEdges) {
            if (!visibleIdSet.has(edge.source) || !visibleIdSet.has(edge.target)) continue;
            const srcNode = nodeById.get(edge.source)!;
            const dstNode = nodeById.get(edge.target)!;

            let switchNode: TopologyNodePayload | null = null;
            let leafNode: TopologyNodePayload | null = null;

            if (srcNode.device_type === 'switch' && (dstNode.device_type === 'ap' || dstNode.device_type === 'ip_phone')) {
                switchNode = srcNode;
                leafNode = dstNode;
            } else if (dstNode.device_type === 'switch' && (srcNode.device_type === 'ap' || srcNode.device_type === 'ip_phone')) {
                switchNode = dstNode;
                leafNode = srcNode;
            }

            if (switchNode && leafNode) {
                const cId = `cluster-${switchNode.device_id}-${leafNode.device_type}`;
                if (expandedClusters.value.has(cId)) continue;

                if (!candidates.has(cId)) {
                    candidates.set(cId, {
                        parentId: switchNode.device_id,
                        parentName: switchNode.name,
                        type: leafNode.device_type as 'ap' | 'ip_phone',
                        members: [],
                    });
                }
                const entry = candidates.get(cId)!;
                if (!entry.members.some((m) => m.device_id === leafNode!.device_id)) {
                    entry.members.push(leafNode);
                }
            }
        }

        for (const [cId, group] of candidates.entries()) {
            // Collapse when >= 2 APs or IP phones hang off the same switch
            if (group.members.length < 2) continue;

            for (const m of group.members) {
                clusteredMemberToClusterId.set(m.id, cId);
            }

            const upCount = group.members.filter((m) => m.status === 'up').length;
            const warnCount = group.members.filter((m) => m.status === 'warning').length;
            const downCount = group.members.filter((m) => m.status === 'down' || m.status === 'critical').length;

            // Default cluster coordinate: average of members
            if (!coordsMap.value.has(cId)) {
                const avgX = group.members.reduce((acc, m) => acc + (coordsMap.value.get(m.id)?.x ?? m.pos_x ?? 900), 0) / group.members.length;
                const avgY = group.members.reduce((acc, m) => acc + (coordsMap.value.get(m.id)?.y ?? m.pos_y ?? 260), 0) / group.members.length;
                coordsMap.value.set(cId, { x: Math.round(avgX), y: Math.round(avgY) });
            }

            clusterDefinitions.set(cId, {
                cluster_id: cId,
                parent_device_id: group.parentId,
                parent_device_name: group.parentName,
                group_type: group.type,
                label: group.type === 'ap' ? `กลุ่ม Access Point (${group.members.length})` : `กลุ่ม IP Phone (${group.members.length})`,
                members: group.members,
                up_count: upCount,
                warn_count: warnCount,
                down_count: downCount,
                highlighted: highlightedNodeId.value === cId,
            });
        }
    }

    // 3. Build Vue Flow Nodes (preserving current coordinates without layout jump!)
    const nextNodes: Node[] = [];
    let fallbackIndex = 0;

    for (const dev of visibleDevices) {
        if (clusteredMemberToClusterId.has(dev.id)) continue;

        let pos = coordsMap.value.get(dev.id);
        if (!pos) {
            pos = {
                x: 160 + (fallbackIndex % 4) * 270,
                y: 120 + Math.floor(fallbackIndex / 4) * 160,
            };
            coordsMap.value.set(dev.id, pos);
            fallbackIndex++;
        }

        const data: TopologyNodeData = {
            ...dev,
            highlighted: highlightedNodeId.value === dev.id,
        };

        nextNodes.push({
            id: dev.id,
            type: 'device',
            position: { x: pos.x, y: pos.y },
            data,
        });
    }

    for (const [cId, clusterData] of clusterDefinitions.entries()) {
        const pos = coordsMap.value.get(cId) ?? { x: 950, y: 240 };
        nextNodes.push({
            id: cId,
            type: 'cluster',
            position: { x: pos.x, y: pos.y },
            data: clusterData,
        });
    }

    // 4. Build Vue Flow Edges (deduplicating clustered edges cleanly)
    const nextEdges: Edge[] = [];
    const seenClusterEdges = new Map<string, Edge>();

    for (const edge of rawEdges) {
        if (!visibleIdSet.has(edge.source) || !visibleIdSet.has(edge.target)) continue;

        const mappedSrc = clusteredMemberToClusterId.get(edge.source) ?? edge.source;
        const mappedDst = clusteredMemberToClusterId.get(edge.target) ?? edge.target;
        if (mappedSrc === mappedDst) continue;

        const isClusterEdge = mappedSrc.startsWith('cluster-') || mappedDst.startsWith('cluster-');
        if (isClusterEdge) {
            const cKey = `${mappedSrc}--${mappedDst}`;
            const existing = seenClusterEdges.get(cKey);
            if (existing && existing.data) {
                existing.data.clusterCount = (existing.data.clusterCount ?? 1) + 1;
                existing.data.util_pct = Math.max(existing.data.util_pct, edge.util_pct);
                continue;
            }

            const clusterEdgeData: TopologyEdgeData = {
                ...edge,
                src_port: null,
                dst_port: null,
                showPortLabels: filters.value.showPortLabels,
                showTrafficFlow: filters.value.showTrafficFlow,
                isClusterLink: true,
                clusterCount: 1,
            };

            const vfEdge: Edge = {
                id: `cluster-edge-${cKey}`,
                source: mappedSrc,
                target: mappedDst,
                type: 'traffic',
                data: clusterEdgeData,
            };
            seenClusterEdges.set(cKey, vfEdge);
            nextEdges.push(vfEdge);
            continue;
        }

        const edgeData: TopologyEdgeData = {
            ...edge,
            showPortLabels: filters.value.showPortLabels,
            showTrafficFlow: filters.value.showTrafficFlow,
        };

        nextEdges.push({
            id: edge.id,
            source: mappedSrc,
            target: mappedDst,
            type: 'traffic',
            data: edgeData,
        });
    }

    flowNodes.value = nextNodes;
    flowEdges.value = nextEdges;
}

// Rebuild when filter toggles change
watch(
    () => [
        filters.value.showEndpoints,
        filters.value.showExternalLldp,
        filters.value.showPortLabels,
        filters.value.showTrafficFlow,
        filters.value.groupApAndPhones,
        highlightedNodeId.value,
    ],
    () => {
        rebuildVueFlowGraph();
    }
);

onNodeDragStop(({ node }) => {
    coordsMap.value.set(node.id, {
        x: Math.round(node.position.x),
        y: Math.round(node.position.y),
    });
    if (!node.id.startsWith('cluster-')) {
        hasUnsavedLayout.value = true;
    }
});

function handleNodeClick({ node }: { node: Node }) {
    selectedEdge.value = null;
    if (node.type === 'cluster') {
        selectedNode.value = null;
        selectedCluster.value = node.data as GroupClusterNodeData;
    } else {
        selectedCluster.value = null;
        selectedNode.value = node.data as TopologyNodePayload;
    }
}

function handleEdgeClick({ edge }: { edge: Edge }) {
    selectedNode.value = null;
    selectedCluster.value = null;
    selectedEdge.value = edge.data as TopologyEdgePayload;
}

function handlePaneClick() {
    selectedNode.value = null;
    selectedCluster.value = null;
    selectedEdge.value = null;
    highlightedNodeId.value = null;
}

function expandCluster(clusterId: string) {
    expandedClusters.value.add(clusterId);
    selectedCluster.value = null;
    rebuildVueFlowGraph();
}

watch(
    () => filters.value.groupApAndPhones,
    (enabled) => {
        if (enabled) {
            expandedClusters.value.clear();
        }
    }
);

function focusDeviceOnCanvas(deviceId: number) {
    activeView.value = 'diagram';
    const targetId = String(deviceId);
    highlightedNodeId.value = targetId;

    const rawNode = topology.value.nodes.find((n) => n.device_id === deviceId);
    if (rawNode) {
        if (!rawNode.is_managed && !filters.value.showExternalLldp) {
            filters.value.showExternalLldp = true;
        }
        if (ENDPOINT_TYPES.has(rawNode.device_type) && !filters.value.showEndpoints) {
            filters.value.showEndpoints = true;
        }
        selectedNode.value = rawNode;
        selectedEdge.value = null;
        selectedCluster.value = null;
    }

    nextTick(() => {
        const pos = coordsMap.value.get(targetId);
        if (pos) {
            setCenter(pos.x + 110, pos.y + 38, { zoom: 1.15, duration: 500 });
        }
    });
}

function locateLinkOnDiagram(edge: TopologyEdgePayload) {
    activeView.value = 'diagram';
    selectedNode.value = null;
    selectedCluster.value = null;
    selectedEdge.value = edge;
    highlightedNodeId.value = edge.source;

    nextTick(() => {
        const srcPos = coordsMap.value.get(edge.source);
        const dstPos = coordsMap.value.get(edge.target);
        if (srcPos && dstPos) {
            setCenter((srcPos.x + dstPos.x) / 2 + 110, (srcPos.y + dstPos.y) / 2 + 38, { zoom: 1.05, duration: 500 });
        }
    });
}

function switchToAuditWithFilter(status: string) {
    auditInitialFilter.value = status;
    activeView.value = 'audit';
}

async function runAutoLayout() {
    const newPositions = await computeLayeredPositions(flowNodes.value, flowEdges.value);
    if (newPositions.size === 0) return;

    for (const [id, pos] of newPositions.entries()) {
        coordsMap.value.set(id, pos);
    }

    flowNodes.value = flowNodes.value.map((n) => {
        const p = newPositions.get(n.id);
        return p ? { ...n, position: { x: p.x, y: p.y } } : n;
    });

    hasUnsavedLayout.value = true;
    await nextTick();
    fitView({ padding: 0.14, duration: 450 });
}

async function saveSharedLayout() {
    const positions: Array<{ device_id: number; pos_x: number; pos_y: number }> = [];
    for (const node of topology.value.nodes) {
        const pos = coordsMap.value.get(node.id);
        if (pos) {
            positions.push({
                device_id: node.device_id,
                pos_x: pos.x,
                pos_y: pos.y,
            });
        }
    }
    if (positions.length === 0) return;

    isSavingLayout.value = true;
    try {
        const { data } = await axios.post('/api/topology/layout', {
            map_key: props.mapKey || 'default',
            positions,
        });
        hasUnsavedLayout.value = false;
        topology.value.summary.layout_saved_by = data.layout_saved_by;
        showToast(data.message || 'บันทึกตำแหน่งแผนผังเรียบร้อยแล้ว');
    } catch {
        showToast('เกิดข้อผิดพลาดในการบันทึกตำแหน่งแผนผัง');
    } finally {
        isSavingLayout.value = false;
    }
}

async function exportDiagramPng() {
    if (!canvasWrapperRef.value) return;
    isExportingPng.value = true;
    try {
        const dataUrl = await toPng(canvasWrapperRef.value, {
            backgroundColor: '#0B0F17',
            pixelRatio: 2,
            filter: (el) => {
                if (el instanceof HTMLElement && el.dataset?.exportIgnore === 'true') {
                    return false;
                }
                return true;
            },
        });

        const now = new Date();
        const stamp = `${now.getFullYear()}${String(now.getMonth() + 1).padStart(2, '0')}${String(now.getDate()).padStart(2, '0')}-${String(now.getHours()).padStart(2, '0')}${String(now.getMinutes()).padStart(2, '0')}`;
        const link = document.createElement('a');
        link.download = `netra-topology-${stamp}.png`;
        link.href = dataUrl;
        link.click();
        showToast('ส่งออกรูปภาพแผนผัง PNG เรียบร้อยแล้ว');
    } catch {
        showToast('ไม่สามารถส่งออกไฟล์ PNG ได้');
    } finally {
        isExportingPng.value = false;
    }
}

function toggleFullscreen() {
    if (!canvasWrapperRef.value) return;
    if (!document.fullscreenElement) {
        canvasWrapperRef.value.requestFullscreen?.();
    } else {
        document.exitFullscreen?.();
    }
}

function showToast(msg: string) {
    toastMessage.value = msg;
    setTimeout(() => {
        if (toastMessage.value === msg) {
            toastMessage.value = null;
        }
    }, 3500);
}

// Live Patching without Layout Jump (Spec Section 9.3 #3)
async function pollLiveTopologySilent() {
    try {
        const { data } = await axios.get<TopologyGraphPayload>('/api/topology', {
            params: { map: props.mapKey || 'default' },
        });

        topology.value.summary = data.summary;
        topology.value.unplaced_devices = data.unplaced_devices;

        const prevNodeCount = topology.value.nodes.length;
        const prevEdgeCount = topology.value.edges.length;
        topology.value.nodes = data.nodes;
        topology.value.edges = data.edges;

        syncSavedCoordinates(data);

        if (data.nodes.length !== prevNodeCount || data.edges.length !== prevEdgeCount) {
            rebuildVueFlowGraph();
            return;
        }

        // In-place patch node.data & edge.data so active drags/positions never jump
        const freshNodeMap = new Map(data.nodes.map((n) => [n.id, n]));
        for (const vfNode of flowNodes.value) {
            const fresh = freshNodeMap.get(vfNode.id);
            if (fresh && vfNode.data) {
                Object.assign(vfNode.data, fresh, {
                    highlighted: highlightedNodeId.value === vfNode.id,
                });
            }
        }

        const freshEdgeMap = new Map(data.edges.map((e) => [e.id, e]));
        for (const vfEdge of flowEdges.value) {
            const fresh = freshEdgeMap.get(vfEdge.id);
            if (fresh && vfEdge.data) {
                Object.assign(vfEdge.data, fresh, {
                    showPortLabels: filters.value.showPortLabels,
                    showTrafficFlow: filters.value.showTrafficFlow,
                });
            }
        }
        triggerRef(flowNodes);
        triggerRef(flowEdges);
    } catch {
        // Ignore transient network hiccups during background poll
    }
}

// Instant WebSocket Telemetry Patching via Laravel Reverb (Spec Section 9.3 #3)
function applyRealtimeTelemetryEvent(payload: TelemetryEventPayload) {
    const devUpdates = new Map(payload.devices.map((d) => [String(d.id), d]));
    const linkUpdates = new Map(payload.links.map((l) => [`link-${l.id}`, l]));

    let downDevCount = 0;
    for (const rawNode of topology.value.nodes) {
        const patch = devUpdates.get(rawNode.id);
        if (patch) {
            rawNode.status = patch.status;
            rawNode.latency_ms = patch.latency_ms;
        }
        if (rawNode.status === 'down' || rawNode.status === 'critical') {
            downDevCount++;
        }
    }

    let downLinks = 0;
    let problemLinks = 0;
    for (const rawEdge of topology.value.edges) {
        const patch = linkUpdates.get(rawEdge.id);
        if (patch) {
            rawEdge.status = patch.status;
            rawEdge.speed_mbps = patch.speed_mbps || rawEdge.speed_mbps;
            rawEdge.in_bps = patch.in_bps;
            rawEdge.out_bps = patch.out_bps;
            rawEdge.util_pct = Math.round(patch.util_pct * 10) / 10;
            rawEdge.lag_member_active = patch.lag_member_active;
            rawEdge.lag_member_total = patch.lag_member_total;
        }
        if (rawEdge.status === 'down') {
            downLinks++;
        } else if (['high_util', 'lag_partial', 'stale'].includes(rawEdge.status)) {
            problemLinks++;
        }
    }

    for (const vfNode of flowNodes.value) {
        const patch = devUpdates.get(vfNode.id);
        if (patch && vfNode.data) {
            vfNode.data.status = patch.status;
            vfNode.data.latency_ms = patch.latency_ms;
        }
    }

    for (const vfEdge of flowEdges.value) {
        const patch = linkUpdates.get(vfEdge.id);
        if (patch && vfEdge.data) {
            vfEdge.data.status = patch.status;
            vfEdge.data.speed_mbps = patch.speed_mbps || vfEdge.data.speed_mbps;
            vfEdge.data.in_bps = patch.in_bps;
            vfEdge.data.out_bps = patch.out_bps;
            vfEdge.data.util_pct = Math.round(patch.util_pct * 10) / 10;
            vfEdge.data.lag_member_active = patch.lag_member_active;
            vfEdge.data.lag_member_total = patch.lag_member_total;
        }
    }

    topology.value.summary.down_devices = downDevCount;
    topology.value.summary.down_links = downLinks;
    topology.value.summary.problem_links = problemLinks;
    topology.value.summary.last_updated_at = new Date().toLocaleTimeString('th-TH', { hour12: false });

    triggerRef(flowNodes);
    triggerRef(flowEdges);
}

const { wsConnected } = useReverbTelemetry({
    onTelemetry: applyRealtimeTelemetryEvent,
    onTopologyChanged: pollLiveTopologySilent,
});

let pollTimer: ReturnType<typeof setInterval> | null = null;

onMounted(async () => {
    rebuildVueFlowGraph();

    // If none of the nodes have saved DB coordinates yet, run ELK auto-layout automatically
    const hasAnySavedCoords = topology.value.nodes.some((n) => n.pos_x !== null && n.pos_y !== null);
    if (!hasAnySavedCoords && flowNodes.value.length > 0) {
        await runAutoLayout();
        hasUnsavedLayout.value = false;
    } else {
        await nextTick();
        setTimeout(() => {
            if (props.focusDeviceId) {
                focusDeviceOnCanvas(props.focusDeviceId);
            } else {
                fitView({ padding: 0.14, duration: 300 });
            }
        }, 80);
    }

    pollTimer = setInterval(pollLiveTopologySilent, 60_000);
});

onBeforeUnmount(() => {
    if (pollTimer) clearInterval(pollTimer);
});
</script>

<template>
    <Head title="Network Diagram" />

    <AppLayout title="Network Diagram">
        <div
            ref="canvasWrapperRef"
            class="-m-6 flex flex-col h-[calc(100vh-3.5rem)] bg-[#0B0F17] overflow-hidden"
        >
            <!-- 1. Filter & Control Toolbar -->
            <TopologyToolbar
                v-model:filters="filters"
                v-model:active-view="activeView"
                :zoom-percent="zoomPercent"
                :is-layouting="isLayouting"
                :is-saving-layout="isSavingLayout"
                :is-exporting-png="isExportingPng"
                :has-unsaved-layout="hasUnsavedLayout"
                :searchable-nodes="topology.nodes"
                data-export-ignore="true"
                @focus-node="focusDeviceOnCanvas"
                @zoom-in="zoomIn({ duration: 200 })"
                @zoom-out="zoomOut({ duration: 200 })"
                @fit-view="fitView({ padding: 0.14, duration: 350 })"
                @auto-layout="runAutoLayout"
                @save-layout="saveSharedLayout"
                @export-png="exportDiagramPng"
                @toggle-fullscreen="toggleFullscreen"
            />

            <!-- 2. Top NOC Summary KPI Bar -->
            <TopologySummaryBar
                :summary="topology.summary"
                :show-unplaced-tray="showUnplacedTray"
                :ws-connected="wsConnected"
                data-export-ignore="true"
                @toggle-unplaced="showUnplacedTray = !showUnplacedTray"
                @switch-audit-filter="switchToAuditWithFilter"
            />

            <!-- 3A. Interactive Vue Flow Diagram View -->
            <div v-if="activeView === 'diagram'" class="relative flex-1 flex min-h-0">
                <div class="relative flex-1 h-full">
                    <VueFlow
                        id="netra-topology-flow"
                        v-model:nodes="flowNodes"
                        v-model:edges="flowEdges"
                        :min-zoom="0.25"
                        :max-zoom="2.2"
                        :default-viewport="{ x: 0, y: 0, zoom: 0.9 }"
                        class="bg-[#0B0F17]"
                        @node-click="handleNodeClick"
                        @edge-click="handleEdgeClick"
                        @pane-click="handlePaneClick"
                    >
                        <Background pattern-color="#1E293B" :gap="22" :size="1.3" />

                        <template #node-device="deviceProps">
                            <DeviceNode
                                :id="deviceProps.id"
                                :data="deviceProps.data"
                                :selected="deviceProps.selected"
                            />
                        </template>

                        <template #node-cluster="clusterProps">
                            <GroupClusterNode
                                :id="clusterProps.id"
                                :data="clusterProps.data"
                                :selected="clusterProps.selected"
                                @expand-cluster="expandCluster"
                            />
                        </template>

                        <template #edge-traffic="edgeProps">
                            <TrafficEdge
                                :id="edgeProps.id"
                                :source-x="edgeProps.sourceX"
                                :source-y="edgeProps.sourceY"
                                :target-x="edgeProps.targetX"
                                :target-y="edgeProps.targetY"
                                :source-position="edgeProps.sourcePosition"
                                :target-position="edgeProps.targetPosition"
                                :data="edgeProps.data!"
                                :selected="edgeProps.selected"
                            />
                        </template>

                        <MiniMap
                            data-export-ignore="true"
                            pannable
                            zoomable
                            class="!bg-[#0E131F]/95 !border !border-slate-800 !rounded-xl overflow-hidden"
                            mask-color="rgba(11, 15, 23, 0.72)"
                            :node-color="
                                (n) =>
                                    n.data?.status === 'down'
                                        ? '#EF4444'
                                        : n.data?.status === 'warning'
                                          ? '#F59E0B'
                                          : '#10B981'
                            "
                        />
                    </VueFlow>

                    <!-- Unsaved Drag Hint Banner (Top-Left, matches Reference Screenshot) -->
                    <div
                        v-if="hasUnsavedLayout"
                        data-export-ignore="true"
                        class="absolute top-3 left-3 z-10 px-3 py-1.5 rounded-lg bg-[#111827]/95 border border-slate-700 text-[11px] text-slate-300 shadow-lg flex items-center gap-2"
                    >
                        <span class="w-2 h-2 rounded-full bg-amber-400 animate-pulse"></span>
                        <span>ตำแหน่งที่ลากไว้ถูกเก็บในเซสชันนี้ · กด <strong>'บันทึกตำแหน่ง'</strong> เพื่อให้ทุกคนเห็นเหมือนกัน</span>
                    </div>

                    <!-- Toast Feedback -->
                    <div
                        v-if="toastMessage"
                        data-export-ignore="true"
                        class="absolute top-3 left-1/2 -translate-x-1/2 z-20 px-4 py-2 rounded-xl bg-emerald-600/95 text-white text-xs font-semibold shadow-xl"
                    >
                        {{ toastMessage }}
                    </div>

                    <!-- Unplaced Devices Dashed Amber Box (Top-Right, matches Reference Screenshot) -->
                    <div
                        v-if="showUnplacedTray && topology.unplaced_devices.length > 0"
                        data-export-ignore="true"
                        class="absolute top-3 right-3 z-10 w-64 rounded-xl border border-dashed border-amber-500/60 bg-[#111827]/95 backdrop-blur p-3 shadow-xl space-y-2"
                    >
                        <div class="flex items-center justify-between text-[11px]">
                            <span class="font-semibold text-amber-300">
                                ยังไม่ทราบพอร์ตต่อ ({{ topology.unplaced_devices.length }})
                            </span>
                            <button
                                type="button"
                                class="text-slate-400 hover:text-white text-xs"
                                @click="showUnplacedTray = false"
                            >
                                ×
                            </button>
                        </div>
                        <div class="space-y-1.5 max-h-44 overflow-y-auto">
                            <div
                                v-for="up in topology.unplaced_devices"
                                :key="up.id"
                                class="px-2.5 py-1.5 rounded-lg bg-slate-900/90 border border-slate-800 flex items-center justify-between gap-2 text-[11px]"
                            >
                                <div class="min-w-0">
                                    <div class="font-semibold text-slate-100 truncate">{{ up.name }}</div>
                                    <div class="font-mono text-[10px] text-slate-400">{{ up.ip_address || '—' }}</div>
                                </div>
                                <span
                                    class="w-2 h-2 rounded-full shrink-0"
                                    :class="up.status === 'up' ? 'bg-emerald-400' : 'bg-rose-500'"
                                ></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Slide-over Inspector Drawer -->
                <DeviceDetailDrawer
                    data-export-ignore="true"
                    :selected-node="selectedNode"
                    :selected-cluster="selectedCluster"
                    :selected-edge="selectedEdge"
                    @close="handlePaneClick"
                    @expand-cluster="expandCluster"
                />
            </div>

            <!-- 3B. Link Audit Tabular View ("รายการสาย (ตรวจสอบ)") -->
            <div v-else class="flex-1 overflow-y-auto bg-[#0B0F17]">
                <LinkAuditTable
                    :edges="topology.edges"
                    :initial-status-filter="auditInitialFilter"
                    @locate-link="locateLinkOnDiagram"
                />
            </div>

            <!-- 4. Bottom NOC Legend & Attribution Bar (matches Reference Screenshot) -->
            <footer class="px-4 py-2 bg-[#0E131F] border-t border-slate-800/90 text-[11px] text-slate-400 space-y-0.5 shrink-0">
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                    <span class="inline-flex items-center gap-1.5">
                        <span class="w-4 h-0.5 bg-emerald-500 inline-block"></span> ปกติ
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="w-4 h-0.5 bg-amber-400 inline-block"></span> ใช้งาน ≥70% / มี error
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="w-4 border-t-2 border-dashed border-rose-500 inline-block"></span> สายหลุด
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="w-4 border-t-2 border-dashed border-orange-400 inline-block"></span> บางเส้นในกลุ่มหลุด
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="w-4 border-t-2 border-dotted border-slate-500 inline-block"></span> ไม่พบเพื่อนบ้านแล้ว
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="w-4 border-t-2 border-dashed border-emerald-400 inline-block"></span> ตำแหน่งโดยประมาณ (ยังไม่ยืนยัน)
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="w-4 h-1 bg-emerald-500 rounded inline-block"></span> เส้นหนา = ความเร็วสูง
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="w-3 h-2.5 rounded-sm border border-dashed border-slate-500 inline-block"></span> นอกระบบ (จาก LLDP/CDP)
                    </span>
                </div>
                <div class="text-[10px] text-slate-500">
                    ข้อมูลจาก LLDP/CDP ของสวิตช์ (สาย uplink และอุปกรณ์ที่ประกาศตัว) และตาราง MAC + ARP (เซิร์ฟเวอร์เสียบพอร์ตไหน) · ลากอุปกรณ์เพื่อย้าย · ลากพื้นหลังเพื่อเลื่อน · scroll เพื่อซูม · คลิกอุปกรณ์หรือสายเพื่อดูรายละเอียด
                    <span v-if="topology.summary.layout_saved_by">
                        · ตำแหน่งบันทึกโดย <strong class="text-slate-300">{{ topology.summary.layout_saved_by }}</strong>
                    </span>
                </div>
            </footer>
        </div>
    </AppLayout>
</template>
