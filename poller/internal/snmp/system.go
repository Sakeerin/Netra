package snmp

import (
	"fmt"
	"strings"

	"github.com/gosnmp/gosnmp"
)

type SystemInfo struct {
	SysDescr       string
	SysObjectID    string
	SysUpTimeTicks int64
	SysName        string
}

func FetchSystemInfo(session *gosnmp.GoSNMP) (*SystemInfo, error) {
	oids := []string{
		OIDSysDescr,
		OIDSysObjectID,
		OIDSysUpTime,
		OIDSysName,
	}

	pkt, err := session.Get(oids)
	if err != nil {
		return nil, fmt.Errorf("snmp get system group: %w", err)
	}

	info := &SystemInfo{}
	for _, pdu := range pkt.Variables {
		if pdu.Type == gosnmp.NoSuchObject || pdu.Type == gosnmp.NoSuchInstance {
			continue
		}
		switch pdu.Name {
		case OIDSysDescr:
			info.SysDescr = pduToString(pdu)
		case OIDSysObjectID:
			info.SysObjectID = strings.TrimSpace(pduToString(pdu))
		case OIDSysUpTime:
			info.SysUpTimeTicks = gosnmp.ToBigInt(pdu.Value).Int64()
		case OIDSysName:
			info.SysName = strings.TrimSpace(pduToString(pdu))
		}
	}

	return info, nil
}

func pduToString(pdu gosnmp.SnmpPDU) string {
	switch v := pdu.Value.(type) {
	case []byte:
		return strings.TrimSpace(string(v))
	case string:
		return strings.TrimSpace(v)
	default:
		return strings.TrimSpace(fmt.Sprintf("%v", v))
	}
}
