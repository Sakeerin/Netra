import { ref } from 'vue';
import type { Edge, Node } from '@vue-flow/core';
import type { DeviceType } from '@/types/topology';

const NODE_WIDTH = 224;
const NODE_HEIGHT = 76;

export function useElkLayout() {
    const isLayouting = ref(false);

    /**
     * Assign hierarchical priority hints so WAN/Firewalls sit at the top,
     * Core/Access Switches in the middle, and Servers/APs/Endpoints below.
     */
    function layerPriorityForType(deviceType?: DeviceType | 'cluster'): string {
        switch (deviceType) {
            case 'router':
            case 'firewall':
                return '10';
            case 'switch':
                return '5';
            default:
                return '1';
        }
    }

    async function computeLayeredPositions(
        nodes: Node[],
        edges: Edge[]
    ): Promise<Map<string, { x: number; y: number }>> {
        const positions = new Map<string, { x: number; y: number }>();
        if (nodes.length === 0) {
            return positions;
        }

        isLayouting.value = true;
        try {
            const { default: ELK } = await import('elkjs/lib/elk.bundled.js');
            const elk = new ELK();
            const nodeIds = new Set(nodes.map((n) => n.id));
            const validEdges = edges.filter((e) => nodeIds.has(e.source) && nodeIds.has(e.target) && e.source !== e.target);

            // Orient edges top-down (higher tier -> lower tier) so ELK layered algorithm places Core above Endpoints
            const rankOf = (nodeId: string): number => {
                const found = nodes.find((n) => n.id === nodeId);
                const t = (found?.data?.device_type ?? 'cluster') as DeviceType | 'cluster';
                if (t === 'router' || t === 'firewall') return 0;
                if (t === 'switch') return 1;
                return 2;
            };

            const elkGraph = {
                id: 'netra-root',
                layoutOptions: {
                    'elk.algorithm': 'layered',
                    'elk.direction': 'DOWN',
                    'elk.layered.spacing.nodeNodeBetweenLayers': '135',
                    'elk.spacing.nodeNode': '70',
                    'elk.layered.nodePlacement.strategy': 'BRANDES_KOEPF',
                    'elk.layered.crossingMinimization.strategy': 'LAYER_SWEEP',
                    'elk.padding': '[top=48,left=48,bottom=48,right=48]',
                },
                children: nodes.map((node) => ({
                    id: node.id,
                    width: NODE_WIDTH,
                    height: node.type === 'cluster' ? 88 : NODE_HEIGHT,
                    layoutOptions: {
                        'elk.priority': layerPriorityForType(node.data?.device_type ?? 'cluster'),
                    },
                })),
                edges: validEdges.map((edge) => {
                    const srcRank = rankOf(edge.source);
                    const dstRank = rankOf(edge.target);
                    const sources = srcRank <= dstRank ? [edge.source] : [edge.target];
                    const targets = srcRank <= dstRank ? [edge.target] : [edge.source];

                    return {
                        id: edge.id,
                        sources,
                        targets,
                    };
                }),
            };

            const layouted = await elk.layout(elkGraph);
            for (const child of layouted.children ?? []) {
                positions.set(child.id, {
                    x: Math.round(child.x ?? 0),
                    y: Math.round(child.y ?? 0),
                });
            }

            return positions;
        } finally {
            isLayouting.value = false;
        }
    }

    return {
        isLayouting,
        computeLayeredPositions,
    };
}
