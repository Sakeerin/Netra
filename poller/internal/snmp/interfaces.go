package snmp

import (
	"fmt"
	"net"
	"sort"
	"strconv"
	"strings"

	"github.com/gosnmp/gosnmp"
)

type InterfaceSample struct {
	IfIndex          int
	IfName           string
	IfAlias          string
	IfType           int
	MACAddress       string
	SpeedMbps        int64
	AdminStatus      int16
	OperStatus       int16
	LagMasterIfIndex *int
	InOctets         uint64
	OutOctets        uint64
	InErrors         uint64
	OutErrors        uint64
}

func FetchInterfaces(session *gosnmp.GoSNMP) ([]InterfaceSample, error) {
	byIndex := make(map[int]*InterfaceSample)
	getOrCreate := func(idx int) *InterfaceSample {
		item, ok := byIndex[idx]
		if !ok {
			item = &InterfaceSample{
				IfIndex:     idx,
				AdminStatus: 1,
				OperStatus:  2,
			}
			byIndex[idx] = item
		}
		return item
	}

	walkColumn := func(baseOID string, handler func(ifIndex int, pdu gosnmp.SnmpPDU)) error {
		return session.BulkWalk(baseOID, func(pdu gosnmp.SnmpPDU) error {
			idx, ok := extractLastIndex(baseOID, pdu.Name)
			if !ok || idx <= 0 {
				return nil
			}
			handler(idx, pdu)
			return nil
		})
	}

	// Required column: ifName
	if err := walkColumn(OIDIfName, func(idx int, pdu gosnmp.SnmpPDU) {
		getOrCreate(idx).IfName = pduToString(pdu)
	}); err != nil {
		return nil, fmt.Errorf("walk ifName: %w", err)
	}

	_ = walkColumn(OIDIfAlias, func(idx int, pdu gosnmp.SnmpPDU) {
		getOrCreate(idx).IfAlias = pduToString(pdu)
	})
	_ = walkColumn(OIDIfType, func(idx int, pdu gosnmp.SnmpPDU) {
		getOrCreate(idx).IfType = int(gosnmp.ToBigInt(pdu.Value).Int64())
	})
	_ = walkColumn(OIDIfPhysAddress, func(idx int, pdu gosnmp.SnmpPDU) {
		if raw, ok := pdu.Value.([]byte); ok && len(raw) == 6 {
			mac := net.HardwareAddr(raw).String()
			if mac != "00:00:00:00:00:00" {
				getOrCreate(idx).MACAddress = mac
			}
		}
	})
	_ = walkColumn(OIDIfAdminStatus, func(idx int, pdu gosnmp.SnmpPDU) {
		getOrCreate(idx).AdminStatus = int16(gosnmp.ToBigInt(pdu.Value).Int64())
	})
	_ = walkColumn(OIDIfOperStatus, func(idx int, pdu gosnmp.SnmpPDU) {
		getOrCreate(idx).OperStatus = int16(gosnmp.ToBigInt(pdu.Value).Int64())
	})
	_ = walkColumn(OIDIfHighSpeed, func(idx int, pdu gosnmp.SnmpPDU) {
		getOrCreate(idx).SpeedMbps = gosnmp.ToBigInt(pdu.Value).Int64()
	})

	// Fallback to 32-bit ifSpeed for 10/100M legacy interfaces reporting 0 in ifHighSpeed
	_ = walkColumn(OIDIfSpeed32, func(idx int, pdu gosnmp.SnmpPDU) {
		item := getOrCreate(idx)
		if item.SpeedMbps == 0 {
			bps := gosnmp.ToBigInt(pdu.Value).Int64()
			if bps > 0 {
				item.SpeedMbps = bps / 1_000_000
			}
		}
	})

	// 64-bit High-Capacity Octet Counters (Primary)
	hasHC := false
	_ = walkColumn(OIDIfHCInOctets, func(idx int, pdu gosnmp.SnmpPDU) {
		hasHC = true
		getOrCreate(idx).InOctets = gosnmp.ToBigInt(pdu.Value).Uint64()
	})
	_ = walkColumn(OIDIfHCOutOctets, func(idx int, pdu gosnmp.SnmpPDU) {
		hasHC = true
		getOrCreate(idx).OutOctets = gosnmp.ToBigInt(pdu.Value).Uint64()
	})

	// Fallback to 32-bit counters only if agent lacks ifXTable HC counters
	if !hasHC {
		_ = walkColumn(OIDIfInOctets32, func(idx int, pdu gosnmp.SnmpPDU) {
			getOrCreate(idx).InOctets = gosnmp.ToBigInt(pdu.Value).Uint64()
		})
		_ = walkColumn(OIDIfOutOctets32, func(idx int, pdu gosnmp.SnmpPDU) {
			getOrCreate(idx).OutOctets = gosnmp.ToBigInt(pdu.Value).Uint64()
		})
	}

	_ = walkColumn(OIDIfInErrors, func(idx int, pdu gosnmp.SnmpPDU) {
		getOrCreate(idx).InErrors = gosnmp.ToBigInt(pdu.Value).Uint64()
	})
	_ = walkColumn(OIDIfOutErrors, func(idx int, pdu gosnmp.SnmpPDU) {
		getOrCreate(idx).OutErrors = gosnmp.ToBigInt(pdu.Value).Uint64()
	})

	// Link Aggregation Master Mapping (IEEE8023-LAG-MIB)
	_ = walkColumn(OIDDot3adAggPortAttachedAggID, func(idx int, pdu gosnmp.SnmpPDU) {
		aggID := int(gosnmp.ToBigInt(pdu.Value).Int64())
		if aggID > 0 && aggID != idx {
			val := aggID
			getOrCreate(idx).LagMasterIfIndex = &val
		}
	})

	results := make([]InterfaceSample, 0, len(byIndex))
	for _, sample := range byIndex {
		if sample.IfName == "" || shouldSkipInterface(sample) {
			continue
		}
		results = append(results, *sample)
	}

	sort.Slice(results, func(i, j int) bool {
		return results[i].IfIndex < results[j].IfIndex
	})

	return results, nil
}

func shouldSkipInterface(sample *InterfaceSample) bool {
	// Skip softwareLoopback (24) and null0/loopback virtual interfaces
	if sample.IfType == 24 {
		return true
	}
	lower := strings.ToLower(sample.IfName)
	return lower == "lo" || strings.HasPrefix(lower, "null")
}

func extractLastIndex(baseOID, fullOID string) (int, bool) {
	if !strings.HasPrefix(fullOID, baseOID+".") {
		return 0, false
	}
	suffix := strings.TrimPrefix(fullOID, baseOID+".")
	if strings.Contains(suffix, ".") {
		parts := strings.Split(suffix, ".")
		suffix = parts[len(parts)-1]
	}
	idx, err := strconv.Atoi(suffix)
	if err != nil {
		return 0, false
	}
	return idx, true
}
