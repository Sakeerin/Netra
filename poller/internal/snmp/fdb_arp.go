package snmp

import (
	"fmt"
	"net"
	"strconv"
	"strings"

	"github.com/gosnmp/gosnmp"
)

type FDBEntry struct {
	VLANID     int
	MACAddress string
	IfIndex    int
}

type ARPEntry struct {
	IfIndex    int
	IPAddress  string
	MACAddress string
}

// FetchFDBTable reads Layer-2 MAC forwarding entries from Q-BRIDGE-MIB with fallback to BRIDGE-MIB.
func FetchFDBTable(session *gosnmp.GoSNMP) ([]FDBEntry, error) {
	bridgePortToIfIndex := make(map[int]int)
	_ = session.BulkWalk(OIDDot1dBasePortIfIndex, func(pdu gosnmp.SnmpPDU) error {
		if bridgePort, ok := extractLastIndex(OIDDot1dBasePortIfIndex, pdu.Name); ok && bridgePort > 0 {
			ifIdx := int(gosnmp.ToBigInt(pdu.Value).Int64())
			if ifIdx > 0 {
				bridgePortToIfIndex[bridgePort] = ifIdx
			}
		}
		return nil
	})

	resolveIfIdx := func(bridgePort int) int {
		if ifIdx, ok := bridgePortToIfIndex[bridgePort]; ok {
			return ifIdx
		}
		return bridgePort
	}

	var entries []FDBEntry
	seen := make(map[string]struct{})

	// 1. Try Q-BRIDGE-MIB: dot1qTpFdbPort.<vlanId>.<m1>.<m2>.<m3>.<m4>.<m5>.<m6> = bridgePort
	_ = session.BulkWalk(OIDDot1qTpFdbPort, func(pdu gosnmp.SnmpPDU) error {
		suffix := strings.TrimPrefix(pdu.Name, OIDDot1qTpFdbPort+".")
		parts := strings.Split(suffix, ".")
		if len(parts) < 7 {
			return nil
		}
		vlanID, _ := strconv.Atoi(parts[0])
		mac, ok := parseDecimalMACSlice(parts[len(parts)-6:])
		if !ok {
			return nil
		}
		bridgePort := int(gosnmp.ToBigInt(pdu.Value).Int64())
		if bridgePort <= 0 {
			return nil
		}
		ifIdx := resolveIfIdx(bridgePort)
		dedupKey := fmt.Sprintf("%d:%s", ifIdx, mac)
		if _, exists := seen[dedupKey]; exists {
			return nil
		}
		seen[dedupKey] = struct{}{}
		entries = append(entries, FDBEntry{
			VLANID:     vlanID,
			MACAddress: mac,
			IfIndex:    ifIdx,
		})
		return nil
	})

	// 2. Fallback to BRIDGE-MIB if Q-BRIDGE-MIB returned empty
	if len(entries) == 0 {
		_ = session.BulkWalk(OIDDot1dTpFdbPort, func(pdu gosnmp.SnmpPDU) error {
			suffix := strings.TrimPrefix(pdu.Name, OIDDot1dTpFdbPort+".")
			parts := strings.Split(suffix, ".")
			if len(parts) < 6 {
				return nil
			}
			mac, ok := parseDecimalMACSlice(parts[len(parts)-6:])
			if !ok {
				return nil
			}
			bridgePort := int(gosnmp.ToBigInt(pdu.Value).Int64())
			if bridgePort <= 0 {
				return nil
			}
			ifIdx := resolveIfIdx(bridgePort)
			dedupKey := fmt.Sprintf("%d:%s", ifIdx, mac)
			if _, exists := seen[dedupKey]; exists {
				return nil
			}
			seen[dedupKey] = struct{}{}
			entries = append(entries, FDBEntry{
				VLANID:     1,
				MACAddress: mac,
				IfIndex:    ifIdx,
			})
			return nil
		})
	}

	return entries, nil
}

// FetchARPTable reads IPv4-to-MAC mappings from IP-MIB (ipNetToMediaPhysAddress & ipNetToPhysicalPhysAddress).
func FetchARPTable(session *gosnmp.GoSNMP) ([]ARPEntry, error) {
	var entries []ARPEntry
	seen := make(map[string]struct{})

	// 1. ipNetToMediaPhysAddress.<ifIndex>.<a>.<b>.<c>.<d>
	_ = session.BulkWalk(OIDIpNetToMediaPhysAddress, func(pdu gosnmp.SnmpPDU) error {
		rawMAC, ok := pdu.Value.([]byte)
		if !ok || len(rawMAC) != 6 {
			return nil
		}
		mac := strings.ToLower(net.HardwareAddr(rawMAC).String())
		if mac == "00:00:00:00:00:00" || mac == "ff:ff:ff:ff:ff:ff" {
			return nil
		}

		suffix := strings.TrimPrefix(pdu.Name, OIDIpNetToMediaPhysAddress+".")
		parts := strings.Split(suffix, ".")
		if len(parts) < 5 {
			return nil
		}
		ifIdx, _ := strconv.Atoi(parts[0])
		ipStr := strings.Join(parts[len(parts)-4:], ".")
		if net.ParseIP(ipStr) == nil {
			return nil
		}

		key := ipStr + "|" + mac
		if _, exists := seen[key]; exists {
			return nil
		}
		seen[key] = struct{}{}
		entries = append(entries, ARPEntry{
			IfIndex:    ifIdx,
			IPAddress:  ipStr,
			MACAddress: mac,
		})
		return nil
	})

	// 2. ipNetToPhysicalPhysAddress.<ifIndex>.1(ipv4).4.<a>.<b>.<c>.<d>
	_ = session.BulkWalk(OIDIpNetToPhysicalPhysAddress, func(pdu gosnmp.SnmpPDU) error {
		rawMAC, ok := pdu.Value.([]byte)
		if !ok || len(rawMAC) != 6 {
			return nil
		}
		mac := strings.ToLower(net.HardwareAddr(rawMAC).String())
		if mac == "00:00:00:00:00:00" || mac == "ff:ff:ff:ff:ff:ff" {
			return nil
		}

		suffix := strings.TrimPrefix(pdu.Name, OIDIpNetToPhysicalPhysAddress+".")
		parts := strings.Split(suffix, ".")
		if len(parts) >= 7 && parts[1] == "1" && parts[2] == "4" {
			ifIdx, _ := strconv.Atoi(parts[0])
			ipStr := strings.Join(parts[3:7], ".")
			if net.ParseIP(ipStr) != nil {
				key := ipStr + "|" + mac
				if _, exists := seen[key]; !exists {
					seen[key] = struct{}{}
					entries = append(entries, ARPEntry{
						IfIndex:    ifIdx,
						IPAddress:  ipStr,
						MACAddress: mac,
					})
				}
			}
		}
		return nil
	})

	return entries, nil
}

func parseDecimalMACSlice(parts []string) (string, bool) {
	if len(parts) != 6 {
		return "", false
	}
	raw := make([]byte, 6)
	for i, p := range parts {
		v, err := strconv.Atoi(p)
		if err != nil || v < 0 || v > 255 {
			return "", false
		}
		raw[i] = byte(v)
	}
	mac := strings.ToLower(net.HardwareAddr(raw).String())
	if mac == "00:00:00:00:00:00" || mac == "ff:ff:ff:ff:ff:ff" {
		return "", false
	}
	return mac, true
}
