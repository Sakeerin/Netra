package snmp

import (
	"fmt"
	"net"
	"strconv"
	"strings"

	"github.com/gosnmp/gosnmp"
)

type NeighborRecord struct {
	Protocol         string // "lldp" or "cdp"
	LocalIfIndex     int
	LocalPortName    string
	RemoteMgmtIP     string
	RemoteChassisMAC string
	RemoteSysName    string
	RemoteSysDescr   string
	RemotePortID     string
	RemotePortDesc   string
	RemotePlatform   string
}

// FetchNeighbors discovers Layer-2 neighbors via both LLDP-MIB and CISCO-CDP-MIB.
func FetchNeighbors(session *gosnmp.GoSNMP, localInterfaces []InterfaceSample) ([]NeighborRecord, error) {
	ifByIndex := make(map[int]InterfaceSample, len(localInterfaces))
	ifIndexByName := make(map[string]int, len(localInterfaces)*2)
	for _, iface := range localInterfaces {
		ifByIndex[iface.IfIndex] = iface
		if iface.IfName != "" {
			ifIndexByName[strings.ToLower(strings.TrimSpace(iface.IfName))] = iface.IfIndex
		}
		if iface.IfAlias != "" {
			ifIndexByName[strings.ToLower(strings.TrimSpace(iface.IfAlias))] = iface.IfIndex
		}
	}

	var out []NeighborRecord
	out = append(out, fetchLLDPNeighbors(session, ifByIndex, ifIndexByName)...)
	out = append(out, fetchCDPNeighbors(session, ifByIndex)...)
	return out, nil
}

func fetchLLDPNeighbors(
	session *gosnmp.GoSNMP,
	ifByIndex map[int]InterfaceSample,
	ifIndexByName map[string]int,
) []NeighborRecord {
	locPortNames := make(map[int]string)

	_ = session.BulkWalk(OIDLldpLocPortId, func(pdu gosnmp.SnmpPDU) error {
		if portNum, ok := extractLastIndex(OIDLldpLocPortId, pdu.Name); ok && portNum > 0 {
			locPortNames[portNum] = pduToString(pdu)
		}
		return nil
	})
	_ = session.BulkWalk(OIDLldpLocPortDesc, func(pdu gosnmp.SnmpPDU) error {
		if portNum, ok := extractLastIndex(OIDLldpLocPortDesc, pdu.Name); ok && portNum > 0 {
			if locPortNames[portNum] == "" {
				locPortNames[portNum] = pduToString(pdu)
			}
		}
		return nil
	})

	// Key for lldpRemTable: "timeMark.localPortNum.remIndex"
	type remEntry struct {
		localPortNum   int
		chassisSubtype int
		chassisRaw     []byte
		chassisStr     string
		portSubtype    int
		portRaw        []byte
		portStr        string
		portDesc       string
		sysName        string
		sysDesc        string
		mgmtIP         string
	}

	remMap := make(map[string]*remEntry)
	getRem := func(baseOID, fullOID string) *remEntry {
		suffix := strings.TrimPrefix(fullOID, baseOID+".")
		parts := strings.Split(suffix, ".")
		if len(parts) < 3 {
			return nil
		}
		localPortNum, err := strconv.Atoi(parts[1])
		if err != nil || localPortNum <= 0 {
			return nil
		}
		key := parts[0] + "." + parts[1] + "." + parts[2]
		item, ok := remMap[key]
		if !ok {
			item = &remEntry{localPortNum: localPortNum}
			remMap[key] = item
		}
		return item
	}

	_ = session.BulkWalk(OIDLldpRemChassisIdSubtype, func(pdu gosnmp.SnmpPDU) error {
		if item := getRem(OIDLldpRemChassisIdSubtype, pdu.Name); item != nil {
			item.chassisSubtype = int(gosnmp.ToBigInt(pdu.Value).Int64())
		}
		return nil
	})
	_ = session.BulkWalk(OIDLldpRemChassisId, func(pdu gosnmp.SnmpPDU) error {
		if item := getRem(OIDLldpRemChassisId, pdu.Name); item != nil {
			if raw, ok := pdu.Value.([]byte); ok {
				item.chassisRaw = append([]byte(nil), raw...)
			}
			item.chassisStr = pduToString(pdu)
		}
		return nil
	})
	_ = session.BulkWalk(OIDLldpRemPortIdSubtype, func(pdu gosnmp.SnmpPDU) error {
		if item := getRem(OIDLldpRemPortIdSubtype, pdu.Name); item != nil {
			item.portSubtype = int(gosnmp.ToBigInt(pdu.Value).Int64())
		}
		return nil
	})
	_ = session.BulkWalk(OIDLldpRemPortId, func(pdu gosnmp.SnmpPDU) error {
		if item := getRem(OIDLldpRemPortId, pdu.Name); item != nil {
			if raw, ok := pdu.Value.([]byte); ok {
				item.portRaw = append([]byte(nil), raw...)
			}
			item.portStr = pduToString(pdu)
		}
		return nil
	})
	_ = session.BulkWalk(OIDLldpRemPortDesc, func(pdu gosnmp.SnmpPDU) error {
		if item := getRem(OIDLldpRemPortDesc, pdu.Name); item != nil {
			item.portDesc = pduToString(pdu)
		}
		return nil
	})
	_ = session.BulkWalk(OIDLldpRemSysName, func(pdu gosnmp.SnmpPDU) error {
		if item := getRem(OIDLldpRemSysName, pdu.Name); item != nil {
			item.sysName = pduToString(pdu)
		}
		return nil
	})
	_ = session.BulkWalk(OIDLldpRemSysDesc, func(pdu gosnmp.SnmpPDU) error {
		if item := getRem(OIDLldpRemSysDesc, pdu.Name); item != nil {
			item.sysDesc = pduToString(pdu)
		}
		return nil
	})

	// Extract IPv4 management address from lldpRemManAddrTable index:
	// timeMark.localPortNum.remIndex.addrSubtype(1=IPv4).addrLen(4).a.b.c.d
	_ = session.BulkWalk(OIDLldpRemManAddrIfSubtype, func(pdu gosnmp.SnmpPDU) error {
		suffix := strings.TrimPrefix(pdu.Name, OIDLldpRemManAddrIfSubtype+".")
		parts := strings.Split(suffix, ".")
		if len(parts) >= 9 && parts[3] == "1" && parts[4] == "4" {
			key := parts[0] + "." + parts[1] + "." + parts[2]
			if item, ok := remMap[key]; ok && item.mgmtIP == "" {
				ipStr := strings.Join(parts[5:9], ".")
				if net.ParseIP(ipStr) != nil {
					item.mgmtIP = ipStr
				}
			}
		}
		return nil
	})

	results := make([]NeighborRecord, 0, len(remMap))
	for _, entry := range remMap {
		localPortName := locPortNames[entry.localPortNum]
		localIfIdx := resolveLocalIfIndex(entry.localPortNum, localPortName, ifByIndex, ifIndexByName)
		if localPortName == "" {
			if iface, ok := ifByIndex[localIfIdx]; ok {
				localPortName = iface.IfName
			}
		}

		var chassisMAC string
		// Subtype 4 = macAddress
		if (entry.chassisSubtype == 4 || len(entry.chassisRaw) == 6) && len(entry.chassisRaw) == 6 {
			chassisMAC = strings.ToLower(net.HardwareAddr(entry.chassisRaw).String())
		} else if parsedMAC := tryParseMACString(entry.chassisStr); parsedMAC != "" {
			chassisMAC = parsedMAC
		}

		remotePort := entry.portStr
		if entry.portSubtype == 3 && len(entry.portRaw) == 6 {
			remotePort = strings.ToLower(net.HardwareAddr(entry.portRaw).String())
		}
		if remotePort == "" {
			remotePort = entry.portDesc
		}

		if entry.sysName == "" && chassisMAC == "" && entry.mgmtIP == "" {
			continue
		}

		results = append(results, NeighborRecord{
			Protocol:         "lldp",
			LocalIfIndex:     localIfIdx,
			LocalPortName:    localPortName,
			RemoteMgmtIP:     entry.mgmtIP,
			RemoteChassisMAC: chassisMAC,
			RemoteSysName:    entry.sysName,
			RemoteSysDescr:   entry.sysDesc,
			RemotePortID:     remotePort,
			RemotePortDesc:   entry.portDesc,
		})
	}

	return results
}

func fetchCDPNeighbors(session *gosnmp.GoSNMP, ifByIndex map[int]InterfaceSample) []NeighborRecord {
	type cdpEntry struct {
		localIfIdx int
		mgmtIP     string
		deviceID   string
		devicePort string
		platform   string
		version    string
	}

	cdpMap := make(map[string]*cdpEntry)
	getCDP := func(baseOID, fullOID string) *cdpEntry {
		suffix := strings.TrimPrefix(fullOID, baseOID+".")
		parts := strings.Split(suffix, ".")
		if len(parts) < 2 {
			return nil
		}
		ifIdx, err := strconv.Atoi(parts[0])
		if err != nil || ifIdx <= 0 {
			return nil
		}
		key := parts[0] + "." + parts[1]
		item, ok := cdpMap[key]
		if !ok {
			item = &cdpEntry{localIfIdx: ifIdx}
			cdpMap[key] = item
		}
		return item
	}

	_ = session.BulkWalk(OIDCdpCacheAddress, func(pdu gosnmp.SnmpPDU) error {
		if item := getCDP(OIDCdpCacheAddress, pdu.Name); item != nil {
			if raw, ok := pdu.Value.([]byte); ok && len(raw) == 4 {
				item.mgmtIP = net.IP(raw).String()
			}
		}
		return nil
	})
	_ = session.BulkWalk(OIDCdpCacheDeviceId, func(pdu gosnmp.SnmpPDU) error {
		if item := getCDP(OIDCdpCacheDeviceId, pdu.Name); item != nil {
			item.deviceID = pduToString(pdu)
		}
		return nil
	})
	_ = session.BulkWalk(OIDCdpCacheDevicePort, func(pdu gosnmp.SnmpPDU) error {
		if item := getCDP(OIDCdpCacheDevicePort, pdu.Name); item != nil {
			item.devicePort = pduToString(pdu)
		}
		return nil
	})
	_ = session.BulkWalk(OIDCdpCachePlatform, func(pdu gosnmp.SnmpPDU) error {
		if item := getCDP(OIDCdpCachePlatform, pdu.Name); item != nil {
			item.platform = pduToString(pdu)
		}
		return nil
	})
	_ = session.BulkWalk(OIDCdpCacheVersion, func(pdu gosnmp.SnmpPDU) error {
		if item := getCDP(OIDCdpCacheVersion, pdu.Name); item != nil {
			item.version = pduToString(pdu)
		}
		return nil
	})

	results := make([]NeighborRecord, 0, len(cdpMap))
	for _, entry := range cdpMap {
		if entry.deviceID == "" && entry.mgmtIP == "" {
			continue
		}
		localPortName := ""
		if iface, ok := ifByIndex[entry.localIfIdx]; ok {
			localPortName = iface.IfName
		}
		descr := strings.TrimSpace(entry.platform + " " + entry.version)
		results = append(results, NeighborRecord{
			Protocol:       "cdp",
			LocalIfIndex:   entry.localIfIdx,
			LocalPortName:  localPortName,
			RemoteMgmtIP:   entry.mgmtIP,
			RemoteSysName:  entry.deviceID,
			RemoteSysDescr: descr,
			RemotePortID:   entry.devicePort,
			RemotePlatform: entry.platform,
		})
	}

	return results
}

func resolveLocalIfIndex(
	lldpPortNum int,
	portLabel string,
	ifByIndex map[int]InterfaceSample,
	ifIndexByName map[string]int,
) int {
	if portLabel != "" {
		if idx, ok := ifIndexByName[strings.ToLower(strings.TrimSpace(portLabel))]; ok {
			return idx
		}
	}
	if _, ok := ifByIndex[lldpPortNum]; ok {
		return lldpPortNum
	}
	return lldpPortNum
}

func tryParseMACString(raw string) string {
	clean := strings.TrimSpace(raw)
	if hw, err := net.ParseMAC(clean); err == nil && len(hw) == 6 {
		return strings.ToLower(hw.String())
	}
	if len(clean) == 12 {
		hw, err := net.ParseMAC(fmt.Sprintf("%s:%s:%s:%s:%s:%s",
			clean[0:2], clean[2:4], clean[4:6], clean[6:8], clean[8:10], clean[10:12]))
		if err == nil {
			return strings.ToLower(hw.String())
		}
	}
	return ""
}
