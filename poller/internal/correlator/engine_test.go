package correlator

import (
	"fmt"
	"testing"

	"github.com/netra-monitoring/poller/internal/snmp"
)

func TestCorrelate_BidirectionalLLDPDeduplicatesSingleConfirmedLink(t *testing.T) {
	snap := Snapshot{
		Devices: []KnownDevice{
			{ID: 1, Name: "Cisco C1300-24XS", SysName: "c1300-core.hq.local", IPAddress: "10.0.1.200", MACAddress: "00:1a:2b:10:01:c8", DeviceType: "switch", Status: "up", IsManaged: true},
			{ID: 2, Name: "DELL X1026P", SysName: "dell-x1026p", IPAddress: "10.0.1.100", MACAddress: "00:1a:2b:10:01:64", DeviceType: "switch", Status: "up", IsManaged: true},
		},
		Interfaces: []KnownInterface{
			{ID: 10, DeviceID: 1, IfIndex: 2, IfName: "Te1/0/2", SpeedMbps: 10000, OperStatus: 1, UtilPct: 6.5},
			{ID: 20, DeviceID: 2, IfIndex: 25, IfName: "Te1/0/1", SpeedMbps: 10000, OperStatus: 1, UtilPct: 6.5},
		},
		Neighbors: map[int64][]snmp.NeighborRecord{
			1: {
				{
					Protocol:      "lldp",
					LocalIfIndex:  2,
					LocalPortName: "Te1/0/2",
					RemoteMgmtIP:  "10.0.1.100",
					RemoteSysName: "dell-x1026p.hq.local",
					RemotePortID:  "TenGigabitEthernet1/0/1",
				},
			},
			2: {
				{
					Protocol:      "cdp", // Even if other side reports CDP, LLDP wins & deduplicates!
					LocalIfIndex:  25,
					LocalPortName: "Te1/0/1",
					RemoteMgmtIP:  "10.0.1.200",
					RemoteSysName: "c1300-core",
					RemotePortID:  "Te1/0/2",
				},
			},
		},
	}

	res := Correlate(snap)
	if len(res.Links) != 1 {
		t.Fatalf("expected 1 deduplicated link, got %d: %+v", len(res.Links), res.Links)
	}

	link := res.Links[0]
	if link.Confidence != "confirmed" || link.DiscoveryProtocol != "lldp" {
		t.Errorf("expected confirmed lldp link, got %+v", link)
	}
	if link.SrcDeviceID != 1 || link.DstDeviceID != 2 {
		t.Errorf("expected canonical order 1 -> 2, got %d -> %d", link.SrcDeviceID, link.DstDeviceID)
	}
	if link.Status != "up" || link.SpeedMbps != 10000 {
		t.Errorf("expected status=up speed=10000, got status=%s speed=%d", link.Status, link.SpeedMbps)
	}
	if len(res.UplinkInterfaceIDs) != 2 {
		t.Errorf("expected both switch trunk ports marked as uplinks, got %v", res.UplinkInterfaceIDs)
	}
}

func TestCorrelate_LAGGroupingAndPartialDegradation(t *testing.T) {
	masterPo1 := 100
	masterBond0 := 5

	snap := Snapshot{
		Devices: []KnownDevice{
			{ID: 1, Name: "Cisco C1300-24XS", IPAddress: "10.0.1.200", DeviceType: "switch", Status: "up", IsManaged: true},
			{ID: 5, Name: "WiseNAS", IPAddress: "10.0.1.7", DeviceType: "nas", Status: "up", IsManaged: true},
		},
		Interfaces: []KnownInterface{
			{ID: 100, DeviceID: 1, IfIndex: 100, IfName: "Po1", SpeedMbps: 20000, OperStatus: 1},
			{ID: 103, DeviceID: 1, IfIndex: 3, IfName: "Te1/0/3", SpeedMbps: 10000, OperStatus: 1, LagMasterIfIndex: &masterPo1},
			{ID: 104, DeviceID: 1, IfIndex: 4, IfName: "Te1/0/4", SpeedMbps: 10000, OperStatus: 2, LagMasterIfIndex: &masterPo1}, // 1 member DOWN!
			{ID: 500, DeviceID: 5, IfIndex: 5, IfName: "bond0", SpeedMbps: 20000, OperStatus: 1},
			{ID: 501, DeviceID: 5, IfIndex: 1, IfName: "ix0", SpeedMbps: 10000, OperStatus: 1, LagMasterIfIndex: &masterBond0},
			{ID: 502, DeviceID: 5, IfIndex: 2, IfName: "ix1", SpeedMbps: 10000, OperStatus: 2, LagMasterIfIndex: &masterBond0},
		},
		Neighbors: map[int64][]snmp.NeighborRecord{
			1: {
				{Protocol: "lldp", LocalIfIndex: 3, RemoteMgmtIP: "10.0.1.7", RemotePortID: "ix0"},
				{Protocol: "lldp", LocalIfIndex: 4, RemoteMgmtIP: "10.0.1.7", RemotePortID: "ix1"},
			},
		},
	}

	res := Correlate(snap)
	if len(res.Links) != 1 {
		t.Fatalf("expected 1 grouped LAG link, got %d: %+v", len(res.Links), res.Links)
	}

	lag := res.Links[0]
	if !lag.IsLAG {
		t.Fatalf("expected IsLAG=true")
	}
	if lag.LagMemberTotal != 2 || lag.LagMemberActive != 1 {
		t.Errorf("expected LAG members 1/2 active, got %d/%d", lag.LagMemberActive, lag.LagMemberTotal)
	}
	if lag.Status != "lag_partial" {
		t.Errorf("expected status=lag_partial, got %s", lag.Status)
	}
	if lag.SpeedMbps != 10000 {
		t.Errorf("expected active speed 10000 Mbps, got %d", lag.SpeedMbps)
	}
}

func TestCorrelate_Tier2MacArpFiltersUplinksAndPicksClosestAccessPort(t *testing.T) {
	// Core Switch (ID 1) <-> Access Switch (ID 2) via Uplink Te1/0/2 <-> Gi1/0/24.
	// Endpoint Server (ID 8, IP 10.0.1.9) has MAC learned via ARP.
	// Core Switch learns Server MAC on its Uplink Te1/0/2 (MUST BE IGNORED!)
	// Access Switch learns Server MAC on Access Port Gi1/0/5 (1 MAC -> MUST BE CHOSEN!)
	// Hypervisor (ID 6, Proxmox) is on Access Switch Port Gi1/0/19 with 25 VM MACs (>20 MACs allowed ONLY for hypervisor!)
	// Normal Server (ID 9) on Port Gi1/0/20 with 25 MACs -> MUST BE SKIPPED (>20 MACs on non-hypervisor)!

	fdbAccess := []snmp.FDBEntry{
		// Access port Gi1/0/5 (ifIndex 5): only 1 MAC (Server 8)
		{VLANID: 10, MACAddress: "e8:6a:64:10:01:09", IfIndex: 5},
	}
	// Port Gi1/0/19 (ifIndex 19): 25 MACs including Proxmox Hypervisor (ID 6)
	fdbAccess = append(fdbAccess, snmp.FDBEntry{VLANID: 10, MACAddress: "bc:24:11:10:01:14", IfIndex: 19})
	for i := 1; i <= 24; i++ {
		fdbAccess = append(fdbAccess, snmp.FDBEntry{VLANID: 10, MACAddress: fmt.Sprintf("02:00:00:00:01:%02x", i), IfIndex: 19})
	}
	// Port Gi1/0/20 (ifIndex 20): 25 MACs including normal Server (ID 9) -> should be rejected!
	fdbAccess = append(fdbAccess, snmp.FDBEntry{VLANID: 10, MACAddress: "aa:bb:cc:10:01:99", IfIndex: 20})
	for i := 1; i <= 24; i++ {
		fdbAccess = append(fdbAccess, snmp.FDBEntry{VLANID: 10, MACAddress: fmt.Sprintf("02:00:00:00:02:%02x", i), IfIndex: 20})
	}

	snap := Snapshot{
		Devices: []KnownDevice{
			{ID: 1, Name: "Core Switch", IPAddress: "10.0.1.200", DeviceType: "switch", Status: "up", IsManaged: true},
			{ID: 2, Name: "Access Switch", IPAddress: "10.0.1.100", DeviceType: "switch", Status: "up", IsManaged: true},
			{ID: 6, Name: "pve", IPAddress: "10.0.1.20", DeviceType: "hypervisor", Status: "up", IsManaged: true},
			{ID: 8, Name: "THINKSTATIONPG01", IPAddress: "10.0.1.9", DeviceType: "server", Status: "up", IsManaged: true},
			{ID: 9, Name: "UnmanagedHubServer", IPAddress: "10.0.1.99", DeviceType: "server", Status: "up", IsManaged: true},
		},
		Interfaces: []KnownInterface{
			{ID: 10, DeviceID: 1, IfIndex: 2, IfName: "Te1/0/2", SpeedMbps: 10000, OperStatus: 1},
			{ID: 24, DeviceID: 2, IfIndex: 24, IfName: "Gi1/0/24", SpeedMbps: 10000, OperStatus: 1},
			{ID: 25, DeviceID: 2, IfIndex: 5, IfName: "Gi1/0/5", SpeedMbps: 1000, OperStatus: 1},
			{ID: 26, DeviceID: 2, IfIndex: 19, IfName: "Gi1/0/19", SpeedMbps: 1000, OperStatus: 1},
			{ID: 27, DeviceID: 2, IfIndex: 20, IfName: "Gi1/0/20", SpeedMbps: 1000, OperStatus: 1},
		},
		Neighbors: map[int64][]snmp.NeighborRecord{
			1: {{Protocol: "lldp", LocalIfIndex: 2, RemoteMgmtIP: "10.0.1.100", RemotePortID: "Gi1/0/24"}},
		},
		FDB: map[int64][]snmp.FDBEntry{
			1: {
				// Core sees Server 8 on Uplink Te1/0/2 -> MUST BE FILTERED OUT!
				{VLANID: 10, MACAddress: "e8:6a:64:10:01:09", IfIndex: 2},
			},
			2: fdbAccess,
		},
		ARP: []snmp.ARPEntry{
			{IPAddress: "10.0.1.9", MACAddress: "e8:6a:64:10:01:09"},
			{IPAddress: "10.0.1.20", MACAddress: "bc:24:11:10:01:14"},
			{IPAddress: "10.0.1.99", MACAddress: "aa:bb:cc:10:01:99"},
		},
	}

	res := Correlate(snap)

	// Expected links:
	// 1) Tier 1 Core <-> Access
	// 2) Tier 2 Access Gi1/0/19 -> Hypervisor pve (ID 6)
	// 3) Tier 2 Access Gi1/0/5  -> Server THINKSTATIONPG01 (ID 8)
	// (Server ID 9 on Gi1/0/20 with 25 MACs MUST NOT be linked!)
	if len(res.Links) != 3 {
		t.Fatalf("expected 3 correlated links, got %d: %+v", len(res.Links), res.Links)
	}

	var serverLink, pveLink *CorrelatedLink
	for i := range res.Links {
		l := &res.Links[i]
		if l.DstDeviceID == 8 {
			serverLink = l
		}
		if l.DstDeviceID == 6 {
			pveLink = l
		}
		if l.DstDeviceID == 9 {
			t.Fatalf("non-hypervisor server on >20 MAC trunk port should have been filtered out!")
		}
	}

	if serverLink == nil || serverLink.SrcDeviceID != 2 || *serverLink.SrcInterfaceID != 25 || serverLink.Confidence != "estimated" {
		t.Fatalf("expected server 8 linked to Access Switch interface 25 as estimated, got %+v", serverLink)
	}
	if pveLink == nil || pveLink.SrcDeviceID != 2 || *pveLink.SrcInterfaceID != 26 || pveLink.Confidence != "estimated" {
		t.Fatalf("expected hypervisor 6 linked to Access Switch interface 26 as estimated, got %+v", pveLink)
	}
}

func TestCorrelate_ExternalUnmanagedLLDPNeighborDiscovered(t *testing.T) {
	snap := Snapshot{
		Devices: []KnownDevice{
			{ID: 1, Name: "Core Switch", IPAddress: "10.0.1.200", DeviceType: "switch", Status: "up", IsManaged: true},
		},
		Interfaces: []KnownInterface{
			{ID: 11, DeviceID: 1, IfIndex: 1, IfName: "Te1/0/1", SpeedMbps: 10000, OperStatus: 1},
		},
		Neighbors: map[int64][]snmp.NeighborRecord{
			1: {
				{
					Protocol:         "lldp",
					LocalIfIndex:     1,
					RemoteChassisMAC: "f4:cf:e2:99:00:01",
					RemoteSysName:    "isp-metro-nid01",
					RemoteSysDescr:   "Cisco ME-3400 Carrier Router",
					RemotePortID:     "Gi0/1",
				},
			},
		},
	}

	res := Correlate(snap)
	if len(res.ExternalDevices) != 1 {
		t.Fatalf("expected 1 external virtual device, got %d", len(res.ExternalDevices))
	}
	if res.ExternalDevices[0].Name != "isp-metro-nid01" {
		t.Errorf("unexpected external device name: %s", res.ExternalDevices[0].Name)
	}
	if len(res.Links) != 1 || res.Links[0].DstExternalKey == "" {
		t.Fatalf("expected 1 link pointing to external device key, got %+v", res.Links)
	}
}
