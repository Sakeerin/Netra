package snmp

// Standard MIB OID constants per Netra Specification Section 7.1.
const (
	// SNMPv2-MIB System Group
	OIDSysDescr    = ".1.3.6.1.2.1.1.1.0"
	OIDSysObjectID = ".1.3.6.1.2.1.1.2.0"
	OIDSysUpTime   = ".1.3.6.1.2.1.1.3.0"
	OIDSysName     = ".1.3.6.1.2.1.1.5.0"

	// IF-MIB (ifTable & ifXTable 64-bit High-Capacity Counters)
	OIDIfType        = ".1.3.6.1.2.1.2.2.1.3"
	OIDIfSpeed32     = ".1.3.6.1.2.1.2.2.1.5"
	OIDIfPhysAddress = ".1.3.6.1.2.1.2.2.1.6"
	OIDIfAdminStatus = ".1.3.6.1.2.1.2.2.1.7"
	OIDIfOperStatus  = ".1.3.6.1.2.1.2.2.1.8"
	OIDIfInOctets32  = ".1.3.6.1.2.1.2.2.1.10"
	OIDIfInErrors    = ".1.3.6.1.2.1.2.2.1.14"
	OIDIfOutOctets32 = ".1.3.6.1.2.1.2.2.1.16"
	OIDIfOutErrors   = ".1.3.6.1.2.1.2.2.1.20"

	OIDIfName        = ".1.3.6.1.2.1.31.1.1.1.1"
	OIDIfHCInOctets  = ".1.3.6.1.2.1.31.1.1.1.6"
	OIDIfHCOutOctets = ".1.3.6.1.2.1.31.1.1.1.10"
	OIDIfHighSpeed   = ".1.3.6.1.2.1.31.1.1.1.15"
	OIDIfAlias       = ".1.3.6.1.2.1.31.1.1.1.18"

	// IEEE8023-LAG-MIB
	OIDDot3adAggPortAttachedAggID = ".1.2.840.10006.300.43.1.2.1.1.13"

	// LLDP-MIB (Layer 2 Neighbors)
	OIDLldpLocPortId              = ".1.0.8802.1.1.2.1.3.7.1.3"
	OIDLldpLocPortDesc            = ".1.0.8802.1.1.2.1.3.7.1.4"
	OIDLldpRemChassisIdSubtype    = ".1.0.8802.1.1.2.1.4.1.1.4"
	OIDLldpRemChassisId           = ".1.0.8802.1.1.2.1.4.1.1.5"
	OIDLldpRemPortIdSubtype       = ".1.0.8802.1.1.2.1.4.1.1.6"
	OIDLldpRemPortId              = ".1.0.8802.1.1.2.1.4.1.1.7"
	OIDLldpRemPortDesc            = ".1.0.8802.1.1.2.1.4.1.1.8"
	OIDLldpRemSysName             = ".1.0.8802.1.1.2.1.4.1.1.9"
	OIDLldpRemSysDesc             = ".1.0.8802.1.1.2.1.4.1.1.10"
	OIDLldpRemManAddrIfSubtype    = ".1.0.8802.1.1.2.1.4.2.1.3"

	// CISCO-CDP-MIB
	OIDCdpCacheAddress    = ".1.3.6.1.4.1.9.9.23.1.2.1.1.4"
	OIDCdpCacheVersion    = ".1.3.6.1.4.1.9.9.23.1.2.1.1.5"
	OIDCdpCacheDeviceId   = ".1.3.6.1.4.1.9.9.23.1.2.1.1.6"
	OIDCdpCacheDevicePort = ".1.3.6.1.4.1.9.9.23.1.2.1.1.7"
	OIDCdpCachePlatform   = ".1.3.6.1.4.1.9.9.23.1.2.1.1.8"

	// BRIDGE-MIB & Q-BRIDGE-MIB (MAC Forwarding Database)
	OIDDot1dBasePortIfIndex = ".1.3.6.1.2.1.17.1.4.1.2"
	OIDDot1dTpFdbPort       = ".1.3.6.1.2.1.17.4.3.1.2"
	OIDDot1qTpFdbPort       = ".1.3.6.1.2.1.17.7.1.2.2.1.2"

	// IP-MIB (ARP / Neighbor Cache)
	OIDIpNetToMediaPhysAddress    = ".1.3.6.1.2.1.4.22.1.2"
	OIDIpNetToPhysicalPhysAddress = ".1.3.6.1.2.1.4.35.1.4"
)
