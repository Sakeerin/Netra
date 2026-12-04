package correlator

import (
	"fmt"
	"sort"
	"strings"

	"github.com/netra-monitoring/poller/internal/snmp"
)

const MaxEndpointPortMACCount = 20

type KnownDevice struct {
	ID         int64
	Name       string
	SysName    string
	IPAddress  string
	MACAddress string
	DeviceType string // switch, firewall, router, ap, server, nas, hypervisor, idrac, ip_phone, unknown
	Status     string
	IsManaged  bool
}

type KnownInterface struct {
	ID               int64
	DeviceID         int64
	IfIndex          int
	IfName           string
	MACAddress       string
	SpeedMbps        int64
	OperStatus       int16 // 1=up, 2=down
	LagMasterIfIndex *int
	UtilPct          float32
}

type Snapshot struct {
	Devices    []KnownDevice
	Interfaces []KnownInterface
	Neighbors  map[int64][]snmp.NeighborRecord
	FDB        map[int64][]snmp.FDBEntry
	ARP        []snmp.ARPEntry
}

type DiscoveredExternalDevice struct {
	ExternalKey string
	Name        string
	SysName     string
	SysDescr    string
	IPAddress   string
	MACAddress  string
	DeviceType  string
}

type CorrelatedLink struct {
	CanonicalKey      string
	SrcDeviceID       int64
	SrcInterfaceID    *int64
	DstDeviceID       int64  // > 0 when target is an existing KnownDevice
	DstExternalKey    string // non-empty when target is a newly discovered External Device
	DstInterfaceID    *int64
	DiscoveryProtocol string // lldp, cdp, mac_arp
	Confidence        string // confirmed, estimated
	IsLAG             bool
	LagMemberTotal    int16
	LagMemberActive   int16
	SpeedMbps         int64
	Status            string // up, high_util, down, lag_partial
}

type ResolvedMacArpRecord struct {
	SwitchID    int64
	InterfaceID int64
	VLANID      int
	MACAddress  string
	IPAddress   string
}

type CorrelationResult struct {
	ExternalDevices    []DiscoveredExternalDevice
	Links              []CorrelatedLink
	UplinkInterfaceIDs []int64
	ResolvedMacArp     []ResolvedMacArpRecord
}

// Correlate executes Netra's 2-Tier Correlation Engine (Section 7.3):
//   - Tier 1: Confirmed links from LLDP/CDP with bidirectional deduplication & LAG grouping
//   - Tier 2: Estimated links from MAC FDB + ARP with strict Uplink & High-MAC filtering
func Correlate(snap Snapshot) CorrelationResult {
	devByID := make(map[int64]KnownDevice, len(snap.Devices))
	devByIP := make(map[string]int64, len(snap.Devices))
	devByMAC := make(map[string]int64, len(snap.Devices)*2)
	devByName := make(map[string]int64, len(snap.Devices)*2)

	for _, d := range snap.Devices {
		devByID[d.ID] = d
		if d.IPAddress != "" {
			devByIP[strings.TrimSpace(d.IPAddress)] = d.ID
		}
		if mac := normalizeMAC(d.MACAddress); mac != "" {
			devByMAC[mac] = d.ID
		}
		if n := normalizeSysName(d.SysName); n != "" {
			devByName[n] = d.ID
		}
		if n := normalizeSysName(d.Name); n != "" {
			if _, exists := devByName[n]; !exists {
				devByName[n] = d.ID
			}
		}
	}

	ifByDevAndIndex := make(map[[2]int64]KnownInterface, len(snap.Interfaces))
	ifByDevAndName := make(map[string]KnownInterface, len(snap.Interfaces))
	ifByID := make(map[int64]KnownInterface, len(snap.Interfaces))
	lagMembersByMaster := make(map[[2]int64][]KnownInterface)

	for _, iface := range snap.Interfaces {
		ifByID[iface.ID] = iface
		ifByDevAndIndex[[2]int64{iface.DeviceID, int64(iface.IfIndex)}] = iface
		if iface.IfName != "" {
			ifByDevAndName[fmt.Sprintf("%d:%s", iface.DeviceID, normalizePortName(iface.IfName))] = iface
		}
		if mac := normalizeMAC(iface.MACAddress); mac != "" {
			if _, exists := devByMAC[mac]; !exists {
				devByMAC[mac] = iface.DeviceID
			}
		}
		if iface.LagMasterIfIndex != nil && *iface.LagMasterIfIndex > 0 {
			masterKey := [2]int64{iface.DeviceID, int64(*iface.LagMasterIfIndex)}
			lagMembersByMaster[masterKey] = append(lagMembersByMaster[masterKey], iface)
		}
	}

	// Build global ARP lookup (MAC -> IP & IP -> MAC)
	ipByMAC := make(map[string]string, len(snap.ARP)+len(snap.Devices))
	for _, arp := range snap.ARP {
		mac := normalizeMAC(arp.MACAddress)
		if mac != "" && arp.IPAddress != "" {
			ipByMAC[mac] = arp.IPAddress
			// Enrich device MAC matching via ARP if KnownDevice only had IPAddress configured
			if devID, ok := devByIP[arp.IPAddress]; ok {
				if _, hasMAC := devByMAC[mac]; !hasMAC {
					devByMAC[mac] = devID
				}
			}
		}
	}
	for _, d := range snap.Devices {
		if mac := normalizeMAC(d.MACAddress); mac != "" && d.IPAddress != "" {
			if _, ok := ipByMAC[mac]; !ok {
				ipByMAC[mac] = d.IPAddress
			}
		}
	}

	// -------------------------------------------------------------------------
	// TIER 1: Confirmed Links (LLDP / CDP) + LAG Grouping + External Discovery
	// -------------------------------------------------------------------------
	type rawTier1Observation struct {
		srcDevID       int64
		srcIface       *KnownInterface
		dstDevID       int64
		dstExternalKey string
		dstIface       *KnownInterface
		protocol       string
	}

	externalByKey := make(map[string]DiscoveredExternalDevice)
	var observations []rawTier1Observation
	uplinkIfSet := make(map[int64]struct{})
	tier1LinkedDevices := make(map[int64]struct{})

	// Deterministic iteration over neighbor map
	srcIDs := make([]int64, 0, len(snap.Neighbors))
	for devID := range snap.Neighbors {
		srcIDs = append(srcIDs, devID)
	}
	sort.Slice(srcIDs, func(i, j int) bool { return srcIDs[i] < srcIDs[j] })

	for _, srcDevID := range srcIDs {
		if _, ok := devByID[srcDevID]; !ok {
			continue
		}
		records := snap.Neighbors[srcDevID]
		for _, rec := range records {
			var srcIfacePtr *KnownInterface
			if iface, ok := ifByDevAndIndex[[2]int64{srcDevID, int64(rec.LocalIfIndex)}]; ok {
				cp := iface
				srcIfacePtr = &cp
			} else if rec.LocalPortName != "" {
				if iface, ok := ifByDevAndName[fmt.Sprintf("%d:%s", srcDevID, normalizePortName(rec.LocalPortName))]; ok {
					cp := iface
					srcIfacePtr = &cp
				}
			}

			// Match target device in strict priority: Mgmt IP -> Chassis MAC -> Normalized sysName
			var dstDevID int64
			if rec.RemoteMgmtIP != "" {
				dstDevID = devByIP[strings.TrimSpace(rec.RemoteMgmtIP)]
			}
			if dstDevID == 0 {
				if mac := normalizeMAC(rec.RemoteChassisMAC); mac != "" {
					dstDevID = devByMAC[mac]
				}
			}
			if dstDevID == 0 {
				if norm := normalizeSysName(rec.RemoteSysName); norm != "" {
					dstDevID = devByName[norm]
				}
			}

			// Skip self-loop
			if dstDevID == srcDevID {
				continue
			}

			if dstDevID > 0 {
				var dstIfacePtr *KnownInterface
				if rec.RemotePortID != "" {
					if iface, ok := ifByDevAndName[fmt.Sprintf("%d:%s", dstDevID, normalizePortName(rec.RemotePortID))]; ok {
						cp := iface
						dstIfacePtr = &cp
					}
				}
				if dstIfacePtr == nil && rec.RemotePortDesc != "" {
					if iface, ok := ifByDevAndName[fmt.Sprintf("%d:%s", dstDevID, normalizePortName(rec.RemotePortDesc))]; ok {
						cp := iface
						dstIfacePtr = &cp
					}
				}

				dstDev := devByID[dstDevID]
				if isInfraDeviceType(dstDev.DeviceType) {
					if srcIfacePtr != nil {
						uplinkIfSet[srcIfacePtr.ID] = struct{}{}
					}
					if dstIfacePtr != nil {
						uplinkIfSet[dstIfacePtr.ID] = struct{}{}
					}
				}

				tier1LinkedDevices[srcDevID] = struct{}{}
				tier1LinkedDevices[dstDevID] = struct{}{}

				observations = append(observations, rawTier1Observation{
					srcDevID: srcDevID,
					srcIface: srcIfacePtr,
					dstDevID: dstDevID,
					dstIface: dstIfacePtr,
					protocol: rec.Protocol,
				})
			} else {
				// Unmanaged External Neighbor discovered via LLDP/CDP
				extKey := buildExternalKey(rec)
				if extKey == "" {
					continue
				}
				if _, exists := externalByKey[extKey]; !exists {
					displayName := strings.TrimSpace(rec.RemoteSysName)
					if displayName == "" {
						if rec.RemoteMgmtIP != "" {
							displayName = "LLDP-" + rec.RemoteMgmtIP
						} else {
							displayName = "LLDP-" + rec.RemoteChassisMAC
						}
					}
					externalByKey[extKey] = DiscoveredExternalDevice{
						ExternalKey: extKey,
						Name:        displayName,
						SysName:     rec.RemoteSysName,
						SysDescr:    rec.RemoteSysDescr,
						IPAddress:   rec.RemoteMgmtIP,
						MACAddress:  normalizeMAC(rec.RemoteChassisMAC),
						DeviceType:  inferExternalDeviceType(rec.RemoteSysDescr, rec.RemotePlatform),
					}
				}

				if srcIfacePtr != nil {
					uplinkIfSet[srcIfacePtr.ID] = struct{}{}
				}
				tier1LinkedDevices[srcDevID] = struct{}{}

				observations = append(observations, rawTier1Observation{
					srcDevID:       srcDevID,
					srcIface:       srcIfacePtr,
					dstExternalKey: extKey,
					protocol:       rec.Protocol,
				})
			}
		}
	}

	// Deduplicate bidirectional physical observations & group LAG members
	type physicalPair struct {
		devA      int64
		ifA       *KnownInterface
		devB      int64
		extKeyB   string
		ifB       *KnownInterface
		protocol  string
	}

	physicalMap := make(map[string]*physicalPair)
	for _, obs := range observations {
		if obs.dstExternalKey != "" {
			ifID := int64(0)
			if obs.srcIface != nil {
				ifID = obs.srcIface.ID
			}
			key := fmt.Sprintf("ext:dev:%d:if:%d--%s", obs.srcDevID, ifID, obs.dstExternalKey)
			existing, ok := physicalMap[key]
			if !ok {
				physicalMap[key] = &physicalPair{
					devA:     obs.srcDevID,
					ifA:      obs.srcIface,
					extKeyB:  obs.dstExternalKey,
					protocol: obs.protocol,
				}
			} else if obs.protocol == "lldp" {
				existing.protocol = "lldp"
			}
			continue
		}

		// Canonical order: smaller device ID first
		devA, ifA := obs.srcDevID, obs.srcIface
		devB, ifB := obs.dstDevID, obs.dstIface
		if devA > devB || (devA == devB && ifaceIDOrZero(ifA) > ifaceIDOrZero(ifB)) {
			devA, devB = devB, devA
			ifA, ifB = ifB, ifA
		}

		key := fmt.Sprintf("dev:%d:if:%d--dev:%d:if:%d", devA, ifaceIDOrZero(ifA), devB, ifaceIDOrZero(ifB))
		existing, ok := physicalMap[key]
		if !ok {
			physicalMap[key] = &physicalPair{
				devA:     devA,
				ifA:      ifA,
				devB:     devB,
				ifB:      ifB,
				protocol: obs.protocol,
			}
		} else {
			if existing.ifA == nil && ifA != nil {
				existing.ifA = ifA
			}
			if existing.ifB == nil && ifB != nil {
				existing.ifB = ifB
			}
			if obs.protocol == "lldp" {
				existing.protocol = "lldp"
			}
		}
	}

	// Group physical links sharing a LAG Master Interface (or multiple LAG members between same device pair)
	type lagGroup struct {
		devA       int64
		masterIfA  int // lag_master_if_index on devA (0 if unbundled on A)
		devB       int64
		masterIfB  int
		protocol   string
		members    []*physicalPair
	}

	lagGroups := make(map[string]*lagGroup)
	var finalLinks []CorrelatedLink

	pairKeys := make([]string, 0, len(physicalMap))
	for k := range physicalMap {
		pairKeys = append(pairKeys, k)
	}
	sort.Strings(pairKeys)

	for _, pk := range pairKeys {
		p := physicalMap[pk]
		masterA := 0
		if p.ifA != nil && p.ifA.LagMasterIfIndex != nil {
			masterA = *p.ifA.LagMasterIfIndex
		}
		masterB := 0
		if p.ifB != nil && p.ifB.LagMasterIfIndex != nil {
			masterB = *p.ifB.LagMasterIfIndex
		}

		// Also check if interface itself IS a Port-Channel/Agg master with member ports in lagMembersByMaster
		var directMasterMembers []KnownInterface
		if p.ifA != nil {
			directMasterMembers = lagMembersByMaster[[2]int64{p.devA, int64(p.ifA.IfIndex)}]
		}

		if p.extKeyB == "" && (masterA > 0 || masterB > 0) {
			gKey := fmt.Sprintf("lag:dev:%d:m:%d--dev:%d:m:%d", p.devA, masterA, p.devB, masterB)
			grp, ok := lagGroups[gKey]
			if !ok {
				grp = &lagGroup{
					devA:      p.devA,
					masterIfA: masterA,
					devB:      p.devB,
					masterIfB: masterB,
					protocol:  p.protocol,
				}
				lagGroups[gKey] = grp
			} else if p.protocol == "lldp" {
				grp.protocol = "lldp"
			}
			grp.members = append(grp.members, p)
			continue
		}

		// Single physical link (or LLDP reported directly on Port-Channel master)
		isLag := len(directMasterMembers) > 1
		totalMembers := int16(1)
		activeMembers := int16(1)
		speed := ifaceSpeed(p.ifA, p.ifB)

		if len(directMasterMembers) > 0 {
			isLag = true
			totalMembers = int16(len(directMasterMembers))
			activeMembers = 0
			var activeSpeed int64
			for _, m := range directMasterMembers {
				if m.OperStatus == 1 {
					activeMembers++
					activeSpeed += m.SpeedMbps
				}
			}
			if activeSpeed > 0 {
				speed = activeSpeed
			}
		} else if !isPairUp(p.ifA, p.ifB, devByID[p.devA], devByID[p.devB]) {
			activeMembers = 0
		}

		status := computeLinkStatus(isLag, activeMembers, totalMembers, p.ifA, p.ifB, devByID[p.devA], devByID[p.devB])

		var srcIfID, dstIfID *int64
		if p.ifA != nil {
			id := p.ifA.ID
			srcIfID = &id
		}
		if p.ifB != nil {
			id := p.ifB.ID
			dstIfID = &id
		}

		finalLinks = append(finalLinks, CorrelatedLink{
			CanonicalKey:      pk,
			SrcDeviceID:       p.devA,
			SrcInterfaceID:    srcIfID,
			DstDeviceID:       p.devB,
			DstExternalKey:    p.extKeyB,
			DstInterfaceID:    dstIfID,
			DiscoveryProtocol: p.protocol,
			Confidence:        "confirmed",
			IsLAG:             isLag,
			LagMemberTotal:    totalMembers,
			LagMemberActive:   activeMembers,
			SpeedMbps:         speed,
			Status:            status,
		})
	}

	// Emit grouped LAG links
	lagKeys := make([]string, 0, len(lagGroups))
	for k := range lagGroups {
		lagKeys = append(lagKeys, k)
	}
	sort.Strings(lagKeys)

	for _, lk := range lagKeys {
		grp := lagGroups[lk]

		// Determine total configured members from lagMembersByMaster if available, else observed members
		allMasterMembers := lagMembersByMaster[[2]int64{grp.devA, int64(grp.masterIfA)}]
		total := int16(len(grp.members))
		var active int16
		var speedSum int64

		if len(allMasterMembers) >= len(grp.members) && len(allMasterMembers) > 0 {
			total = int16(len(allMasterMembers))
			for _, m := range allMasterMembers {
				if m.OperStatus == 1 {
					active++
					speedSum += m.SpeedMbps
				}
			}
		} else {
			for _, m := range grp.members {
				if isPairUp(m.ifA, m.ifB, devByID[grp.devA], devByID[grp.devB]) {
					active++
					speedSum += ifaceSpeed(m.ifA, m.ifB)
				}
			}
		}

		// Prefer pointing SrcInterfaceID / DstInterfaceID to the Port-Channel master interface if present
		var srcIfPtr, dstIfPtr *KnownInterface
		if masterIf, ok := ifByDevAndIndex[[2]int64{grp.devA, int64(grp.masterIfA)}]; ok {
			cp := masterIf
			srcIfPtr = &cp
			if speedSum == 0 && masterIf.SpeedMbps > 0 {
				speedSum = masterIf.SpeedMbps
			}
		} else if len(grp.members) > 0 {
			srcIfPtr = grp.members[0].ifA
		}

		if masterIf, ok := ifByDevAndIndex[[2]int64{grp.devB, int64(grp.masterIfB)}]; ok {
			cp := masterIf
			dstIfPtr = &cp
		} else if len(grp.members) > 0 {
			dstIfPtr = grp.members[0].ifB
		}

		status := computeLinkStatus(true, active, total, srcIfPtr, dstIfPtr, devByID[grp.devA], devByID[grp.devB])

		var srcIfID, dstIfID *int64
		if srcIfPtr != nil {
			id := srcIfPtr.ID
			srcIfID = &id
		}
		if dstIfPtr != nil {
			id := dstIfPtr.ID
			dstIfID = &id
		}

		finalLinks = append(finalLinks, CorrelatedLink{
			CanonicalKey:      lk,
			SrcDeviceID:       grp.devA,
			SrcInterfaceID:    srcIfID,
			DstDeviceID:       grp.devB,
			DstInterfaceID:    dstIfID,
			DiscoveryProtocol: grp.protocol,
			Confidence:        "confirmed",
			IsLAG:             true,
			LagMemberTotal:    total,
			LagMemberActive:   active,
			SpeedMbps:         speedSum,
			Status:            status,
		})
	}

	// -------------------------------------------------------------------------
	// TIER 2: Estimated Links (MAC FDB + ARP) with Uplink & MAC-Count Filtering
	// -------------------------------------------------------------------------
	type portCandidate struct {
		switchID    int64
		iface       KnownInterface
		portMACs    int
	}

	// Count unique MACs learned per switch interface & build ResolvedMacArp
	portMACCount := make(map[int64]int) // interfaceID -> unique MAC count
	candidatesByEndpoint := make(map[int64][]portCandidate)
	var resolvedMacArp []ResolvedMacArpRecord

	fdbSwitchIDs := make([]int64, 0, len(snap.FDB))
	for swID := range snap.FDB {
		fdbSwitchIDs = append(fdbSwitchIDs, swID)
	}
	sort.Slice(fdbSwitchIDs, func(i, j int) bool { return fdbSwitchIDs[i] < fdbSwitchIDs[j] })

	// First pass: count unique MACs per switch port & record MAC+ARP table
	for _, swID := range fdbSwitchIDs {
		seenOnPort := make(map[[2]string]struct{})
		for _, entry := range snap.FDB[swID] {
			mac := normalizeMAC(entry.MACAddress)
			if mac == "" {
				continue
			}
			iface, ok := ifByDevAndIndex[[2]int64{swID, int64(entry.IfIndex)}]
			if !ok {
				continue
			}
			portKey := [2]string{fmt.Sprintf("%d", iface.ID), mac}
			if _, dup := seenOnPort[portKey]; !dup {
				seenOnPort[portKey] = struct{}{}
				portMACCount[iface.ID]++
				resolvedMacArp = append(resolvedMacArp, ResolvedMacArpRecord{
					SwitchID:    swID,
					InterfaceID: iface.ID,
					VLANID:      entry.VLANID,
					MACAddress:  mac,
					IPAddress:   ipByMAC[mac],
				})
			}
		}
	}

	// Second pass: evaluate Tier 2 endpoint candidates
	for _, swID := range fdbSwitchIDs {
		for _, entry := range snap.FDB[swID] {
			mac := normalizeMAC(entry.MACAddress)
			if mac == "" {
				continue
			}
			targetDevID := devByMAC[mac]
			if targetDevID == 0 || targetDevID == swID {
				continue
			}

			// Skip if endpoint already has a Confirmed Tier 1 link!
			if _, hasTier1 := tier1LinkedDevices[targetDevID]; hasTier1 {
				continue
			}

			targetDev := devByID[targetDevID]
			iface, ok := ifByDevAndIndex[[2]int64{swID, int64(entry.IfIndex)}]
			if !ok {
				continue
			}

			// CRITICAL RULE 1: Never attach Tier 2 endpoints onto a confirmed Switch-to-Switch Uplink!
			if _, isUplink := uplinkIfSet[iface.ID]; isUplink {
				continue
			}
			// Also skip if physical port is a member of an uplink LAG master
			if iface.LagMasterIfIndex != nil && *iface.LagMasterIfIndex > 0 {
				if masterIf, ok := ifByDevAndIndex[[2]int64{swID, int64(*iface.LagMasterIfIndex)}]; ok {
					if _, isMasterUplink := uplinkIfSet[masterIf.ID]; isMasterUplink {
						continue
					}
				}
			}

			// CRITICAL RULE 2: Skip high-MAC trunk ports (> 20 MACs) unless target is a Hypervisor (Proxmox/ESXi)
			macCount := portMACCount[iface.ID]
			if macCount > MaxEndpointPortMACCount && targetDev.DeviceType != "hypervisor" {
				continue
			}

			candidatesByEndpoint[targetDevID] = append(candidatesByEndpoint[targetDevID], portCandidate{
				switchID: swID,
				iface:    iface,
				portMACs: macCount,
			})
		}
	}

	// Pick closest Access Port (minimum MAC count on port) for each endpoint
	endpointIDs := make([]int64, 0, len(candidatesByEndpoint))
	for epID := range candidatesByEndpoint {
		endpointIDs = append(endpointIDs, epID)
	}
	sort.Slice(endpointIDs, func(i, j int) bool { return endpointIDs[i] < endpointIDs[j] })

	for _, epID := range endpointIDs {
		cands := candidatesByEndpoint[epID]
		if len(cands) == 0 {
			continue
		}
		sort.Slice(cands, func(i, j int) bool {
			if cands[i].portMACs != cands[j].portMACs {
				return cands[i].portMACs < cands[j].portMACs
			}
			if cands[i].switchID != cands[j].switchID {
				return cands[i].switchID < cands[j].switchID
			}
			return cands[i].iface.IfIndex < cands[j].iface.IfIndex
		})

		best := cands[0]
		srcIf := best.iface
		srcIfID := srcIf.ID
		status := computeLinkStatus(false, boolToInt16(srcIf.OperStatus == 1 && devByID[epID].Status != "down"), 1, &srcIf, nil, devByID[best.switchID], devByID[epID])

		canonical := fmt.Sprintf("mac_arp:dev:%d:if:%d--dev:%d", best.switchID, srcIfID, epID)
		finalLinks = append(finalLinks, CorrelatedLink{
			CanonicalKey:      canonical,
			SrcDeviceID:       best.switchID,
			SrcInterfaceID:    &srcIfID,
			DstDeviceID:       epID,
			DstInterfaceID:    nil,
			DiscoveryProtocol: "mac_arp",
			Confidence:        "estimated",
			IsLAG:             false,
			LagMemberTotal:    1,
			LagMemberActive:   boolToInt16(status != "down"),
			SpeedMbps:         srcIf.SpeedMbps,
			Status:            status,
		})
	}

	// Collect sorted external devices & uplink IDs
	extKeys := make([]string, 0, len(externalByKey))
	for k := range externalByKey {
		extKeys = append(extKeys, k)
	}
	sort.Strings(extKeys)
	extDevices := make([]DiscoveredExternalDevice, 0, len(extKeys))
	for _, k := range extKeys {
		extDevices = append(extDevices, externalByKey[k])
	}

	uplinks := make([]int64, 0, len(uplinkIfSet))
	for id := range uplinkIfSet {
		uplinks = append(uplinks, id)
	}
	sort.Slice(uplinks, func(i, j int) bool { return uplinks[i] < uplinks[j] })

	return CorrelationResult{
		ExternalDevices:    extDevices,
		Links:              finalLinks,
		UplinkInterfaceIDs: uplinks,
		ResolvedMacArp:     resolvedMacArp,
	}
}

func computeLinkStatus(
	isLAG bool,
	activeMembers int16,
	totalMembers int16,
	ifA *KnownInterface,
	ifB *KnownInterface,
	devA KnownDevice,
	devB KnownDevice,
) string {
	if devA.Status == "down" || devB.Status == "down" {
		return "down"
	}
	if isLAG {
		if activeMembers <= 0 {
			return "down"
		}
		if activeMembers < totalMembers {
			return "lag_partial"
		}
	} else {
		if ifA != nil && ifA.OperStatus != 0 && ifA.OperStatus != 1 {
			return "down"
		}
		if ifB != nil && ifB.OperStatus != 0 && ifB.OperStatus != 1 {
			return "down"
		}
	}

	if (ifA != nil && ifA.UtilPct >= 70.0) || (ifB != nil && ifB.UtilPct >= 70.0) {
		return "high_util"
	}
	return "up"
}

func isPairUp(ifA, ifB *KnownInterface, devA, devB KnownDevice) bool {
	if devA.Status == "down" || devB.Status == "down" {
		return false
	}
	if ifA != nil && ifA.OperStatus != 0 && ifA.OperStatus != 1 {
		return false
	}
	if ifB != nil && ifB.OperStatus != 0 && ifB.OperStatus != 1 {
		return false
	}
	return true
}

func ifaceSpeed(ifA, ifB *KnownInterface) int64 {
	if ifA != nil && ifA.SpeedMbps > 0 {
		return ifA.SpeedMbps
	}
	if ifB != nil && ifB.SpeedMbps > 0 {
		return ifB.SpeedMbps
	}
	return 0
}

func ifaceIDOrZero(iface *KnownInterface) int64 {
	if iface == nil {
		return 0
	}
	return iface.ID
}

func boolToInt16(v bool) int16 {
	if v {
		return 1
	}
	return 0
}

func isInfraDeviceType(deviceType string) bool {
	switch strings.ToLower(deviceType) {
	case "switch", "router", "firewall":
		return true
	default:
		return false
	}
}

func inferExternalDeviceType(sysDescr, platform string) string {
	hay := strings.ToLower(sysDescr + " " + platform)
	switch {
	case strings.Contains(hay, "firewall") || strings.Contains(hay, "fortigate"):
		return "firewall"
	case strings.Contains(hay, "ap") || strings.Contains(hay, "wireless") || strings.Contains(hay, "aruba"):
		return "ap"
	case strings.Contains(hay, "phone") || strings.Contains(hay, "sip") || strings.Contains(hay, "yealink"):
		return "ip_phone"
	case strings.Contains(hay, "router") || strings.Contains(hay, "isr") || strings.Contains(hay, "nid"):
		return "router"
	case strings.Contains(hay, "switch") || strings.Contains(hay, "catalyst"):
		return "switch"
	default:
		return "unknown"
	}
}

func buildExternalKey(rec snmp.NeighborRecord) string {
	if rec.RemoteMgmtIP != "" {
		return "ip:" + strings.TrimSpace(rec.RemoteMgmtIP)
	}
	if mac := normalizeMAC(rec.RemoteChassisMAC); mac != "" {
		return "mac:" + mac
	}
	if name := normalizeSysName(rec.RemoteSysName); name != "" {
		return "name:" + name
	}
	return ""
}

func normalizeMAC(mac string) string {
	clean := strings.ToLower(strings.TrimSpace(mac))
	clean = strings.ReplaceAll(clean, "-", ":")
	return clean
}

func normalizeSysName(name string) string {
	clean := strings.ToLower(strings.TrimSpace(name))
	if clean == "" {
		return ""
	}
	// Strip FQDN domain suffix (e.g. "wisenas.hq.local" -> "wisenas", "sw01.corp(SN123)" -> "sw01")
	if paren := strings.IndexByte(clean, '('); paren > 0 {
		clean = clean[:paren]
	}
	if dot := strings.IndexByte(clean, '.'); dot > 0 {
		clean = clean[:dot]
	}
	return strings.TrimSpace(clean)
}

func normalizePortName(port string) string {
	p := strings.ToLower(strings.TrimSpace(port))
	replacer := strings.NewReplacer(
		"tengigabitethernet", "te",
		"twentyfivegigabitethernet", "twe",
		"fortygigabitethernet", "fo",
		"gigabitethernet", "gi",
		"fastethernet", "fa",
		"port-channel", "po",
		" ", "",
	)
	return replacer.Replace(p)
}
