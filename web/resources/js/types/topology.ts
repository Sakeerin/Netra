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

export type DiscoveryProtocol = 'lldp' | 'cdp' | 'mac_arp' | 'manual';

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

export interface TopologyInterfaceBrief {
    id: number;
    if_index: number;
    if_name: string;
    if_alias: string | null;
    speed_mbps: number;
    oper_status: number;
    is_uplink: boolean;
    in_bps: number;
    out_bps: number;
    util_pct: number;
}

export interface TopologyNodePayload {
    id: string;
    device_id: number;
    name: string;
    sys_name: string | null;
    sys_descr: string | null;
    ip_address: string | null;
    mac_address: string | null;
    device_type: DeviceType;
    vendor: string | null;
    model: string | null;
    is_managed: boolean;
    status: DeviceStatus;
    latency_ms: number | null;
    sys_uptime_ticks: number | null;
    last_polled_at: string | null;
    is_estimated: boolean;
    pos_x: number | null;
    pos_y: number | null;
    is_locked: boolean;
    interfaces: TopologyInterfaceBrief[];
}

export interface TopologyNodeData extends TopologyNodePayload {
    highlighted?: boolean;
}

export interface GroupClusterNodeData {
    cluster_id: string;
    parent_device_id: number;
    parent_device_name: string;
    group_type: 'ap' | 'ip_phone';
    label: string;
    members: TopologyNodePayload[];
    up_count: number;
    warn_count: number;
    down_count: number;
    highlighted?: boolean;
}

export interface TopologyEdgePayload {
    id: string;
    link_id: number;
    canonical_key: string;
    source: string;
    target: string;
    src_device_id: number;
    dst_device_id: number;
    src_device_name: string;
    dst_device_name: string;
    src_device_type: DeviceType;
    dst_device_type: DeviceType;
    src_is_managed: boolean;
    dst_is_managed: boolean;
    src_ip: string | null;
    dst_ip: string | null;
    src_port: string | null;
    dst_port: string | null;
    discovery_protocol: DiscoveryProtocol;
    confidence: LinkConfidence;
    is_lag: boolean;
    lag_member_active: number;
    lag_member_total: number;
    speed_mbps: number;
    status: LinkStatus;
    is_uplink: boolean;
    in_bps: number;
    out_bps: number;
    util_pct: number;
    missed_polls: number;
    last_seen_at: string | null;
}

export interface TopologyEdgeData extends TopologyEdgePayload {
    showPortLabels: boolean;
    showTrafficFlow: boolean;
    isClusterLink?: boolean;
    clusterCount?: number;
}

export interface UnplacedDeviceItem {
    id: number;
    name: string;
    ip_address: string | null;
    mac_address: string | null;
    device_type: DeviceType;
    vendor: string | null;
    model: string | null;
    status: DeviceStatus;
    latency_ms: number | null;
}

export interface TopologySummary {
    total_devices: number;
    placed_devices: number;
    total_links: number;
    uplink_links: number;
    down_links: number;
    problem_links: number;
    down_devices: number;
    unplaced_devices: number;
    estimated_devices: number;
    estimated_links: number;
    external_devices: number;
    layout_saved_by: string | null;
    layout_updated_at: string | null;
    last_updated_at: string;
}

export interface TopologyGraphPayload {
    summary: TopologySummary;
    nodes: TopologyNodePayload[];
    edges: TopologyEdgePayload[];
    unplaced_devices: UnplacedDeviceItem[];
}

export interface TopologyFilterState {
    search: string;
    showEndpoints: boolean;
    showExternalLldp: boolean;
    showPortLabels: boolean;
    showTrafficFlow: boolean;
    groupApAndPhones: boolean;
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
        probeIssues?: number;
    };
    pollIntervalSec: number;
    flash: {
        success: string | null;
        error: string | null;
    };
}
