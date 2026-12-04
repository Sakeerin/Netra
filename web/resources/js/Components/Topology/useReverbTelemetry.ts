import { onBeforeUnmount, onMounted, ref } from 'vue';
import type { TelemetryEventPayload } from '@/types/topology';

interface UseReverbTelemetryOptions {
    onTelemetry: (payload: TelemetryEventPayload) => void;
    onTopologyChanged: () => void;
}

/**
 * Native Pusher-Protocol v7 WebSocket Client for Laravel Reverb (`netra.topology` channel).
 * Zero external library overhead, handles ping/pong & automatic exponential-backoff reconnect.
 */
export function useReverbTelemetry(options: UseReverbTelemetryOptions) {
    const wsConnected = ref(false);
    let socket: WebSocket | null = null;
    let reconnectTimer: number | null = null;
    let reconnectAttempt = 0;
    let stopped = false;

    function buildReverbWsUrl(): string | null {
        const appKey = import.meta.env.VITE_REVERB_APP_KEY || 'netra-key';
        if (!appKey) return null;

        const scheme = (import.meta.env.VITE_REVERB_SCHEME || window.location.protocol.replace(':', '')) === 'https' ? 'wss' : 'ws';
        const host = import.meta.env.VITE_REVERB_HOST || window.location.hostname || 'localhost';
        const port = import.meta.env.VITE_REVERB_PORT || '8080';

        return `${scheme}://${host}:${port}/app/${appKey}?protocol=7&client=js&version=8.4.0&flash=false`;
    }

    function connect() {
        if (stopped) return;
        const url = buildReverbWsUrl();
        if (!url) return;

        try {
            socket = new WebSocket(url);
        } catch {
            scheduleReconnect();
            return;
        }

        socket.onopen = () => {
            reconnectAttempt = 0;
        };

        socket.onmessage = (evt) => {
            try {
                const frame = JSON.parse(String(evt.data));
                const eventName: string = frame.event || '';

                if (eventName === 'pusher:connection_established') {
                    wsConnected.value = true;
                    socket?.send(
                        JSON.stringify({
                            event: 'pusher:subscribe',
                            data: { channel: 'netra.topology' },
                        })
                    );
                    return;
                }

                if (eventName === 'pusher:ping') {
                    socket?.send(JSON.stringify({ event: 'pusher:pong', data: {} }));
                    return;
                }

                if (eventName === 'TelemetryUpdated' || eventName === 'App\\Events\\TelemetryUpdated') {
                    const payload: TelemetryEventPayload =
                        typeof frame.data === 'string' ? JSON.parse(frame.data) : frame.data;
                    if (payload && Array.isArray(payload.devices)) {
                        options.onTelemetry(payload);
                    }
                    return;
                }

                if (eventName === 'TopologyChanged' || eventName === 'App\\Events\\TopologyChanged') {
                    options.onTopologyChanged();
                }
            } catch {
                // Ignore malformed WebSocket frames
            }
        };

        socket.onclose = () => {
            wsConnected.value = false;
            socket = null;
            scheduleReconnect();
        };

        socket.onerror = () => {
            socket?.close();
        };
    }

    function scheduleReconnect() {
        if (stopped || reconnectTimer !== null) return;
        const delayMs = Math.min(30_000, 2_000 * Math.pow(1.6, reconnectAttempt++));
        reconnectTimer = window.setTimeout(() => {
            reconnectTimer = null;
            connect();
        }, delayMs);
    }

    onMounted(() => {
        connect();
    });

    onBeforeUnmount(() => {
        stopped = true;
        if (reconnectTimer !== null) {
            clearTimeout(reconnectTimer);
        }
        socket?.close();
    });

    return {
        wsConnected,
    };
}
