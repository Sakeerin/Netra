export type DeviceType =
    | 'switch'
    | 'firewall'
    | 'router'
    | 'ap'
    | 'server'
    | 'nas'
    | 'hypervisor'
    | 'idrac'
    | 'ip_phone'
    | 'unknown';

export type DeviceStatus = 'up' | 'down' | 'warning' | 'critical' | 'unknown';

export type SnmpVersion = 'v2c' | 'v3' | 'none';

export type LinkConfidence = 'confirmed' | 'estimated';

export type LinkStatus = 'up' | 'high_util' | 'down' | 'lag_partial' | 'stale';

export interface DeviceItem {
    id: number;
    name: string;
    sys_name: string | null;
    sys_descr: string | null;
    sys_object_id: string | null;
    ip_address: string | null;
    mac_address: string | null;
    device_type: DeviceType;
    vendor: string | null;
    model: string | null;
    is_managed: boolean;
    snmp_version: SnmpVersion;
    snmp_port: number;
    has_snmp_credentials: boolean;
    snmp_username_hint: string | null;
    snmp_security_level: 'noAuthNoPriv' | 'authNoPriv' | 'authPriv';
    snmp_auth_protocol: 'MD5' | 'SHA' | 'SHA256' | 'SHA512';
    snmp_priv_protocol: 'DES' | 'AES' | 'AES192' | 'AES256';
    status: DeviceStatus;
    latency_ms: number | null;
    sys_uptime_ticks: number | null;
    interfaces_count?: number;
    last_polled_at: string | null;
    created_at: string | null;
    updated_at: string | null;
}

export interface SnmpProbeResponse {
    reachable: boolean;
    protocol: string;
    latency_ms: number | null;
    sys_name: string | null;
    sys_descr: string | null;
    sys_object_id: string | null;
    sys_uptime_ticks: number | null;
    inferred: {
        device_type: DeviceType;
        vendor: string | null;
        model: string | null;
    } | null;
    message: string;
}

export interface TelemetryEventPayload {
    timestamp: string;
    devices: Array<{
        id: number;
        status: DeviceStatus;
        latency_ms: number | null;
    }>;
    links: Array<{
        id: number;
        status: LinkStatus;
        speed_mbps: number;
        in_bps: number;
        out_bps: number;
        util_pct: number;
        lag_member_active: number;
        lag_member_total: number;
    }>;
}

export interface SharedPageProps {
    [key: string]: unknown;
    auth: {
        user: {
            id: number;
            name: string;
            email: string;
            role: string;
        } | null;
    };
    navCounts: {
        openAlerts: number;
        totalDevices: number;
        downDevices: number;
    };
    pollIntervalSec: number;
    flash: {
        success: string | null;
        error: string | null;
    };
}
