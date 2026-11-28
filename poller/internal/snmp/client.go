package snmp

import (
	"context"
	"fmt"
	"strings"
	"time"

	"github.com/gosnmp/gosnmp"
	"github.com/netra-monitoring/poller/internal/config"
)

// NewSession constructs a connected gosnmp session with strict NOC timeouts (2s, 2 retries).
func NewSession(ctx context.Context, target config.DeviceTarget) (*gosnmp.GoSNMP, error) {
	port := target.SNMPPort
	if port == 0 {
		port = 161
	}

	client := &gosnmp.GoSNMP{
		Target:             target.IPAddress,
		Port:               port,
		Timeout:            2 * time.Second,
		Retries:            2,
		MaxOids:            60,
		MaxRepetitions:     25,
		Context:            ctx,
		ExponentialTimeout: false,
	}

	switch strings.ToLower(target.SNMPVersion) {
	case "v2c", "":
		client.Version = gosnmp.Version2c
		community := "public"
		if target.SNMPCredentials.Community != nil && *target.SNMPCredentials.Community != "" {
			community = *target.SNMPCredentials.Community
		}
		client.Community = community

	case "v3":
		client.Version = gosnmp.Version3
		client.SecurityModel = gosnmp.UserSecurityModel
		usm := &gosnmp.UsmSecurityParameters{}
		if target.SNMPCredentials.Username != nil {
			usm.UserName = *target.SNMPCredentials.Username
		}

		authPass := derefString(target.SNMPCredentials.AuthPassphrase)
		privPass := derefString(target.SNMPCredentials.PrivPassphrase)
		secLevel := strings.ToLower(derefString(target.SNMPCredentials.SecurityLevel))

		switch {
		case secLevel == "authpriv" || (secLevel == "" && authPass != "" && privPass != ""):
			client.MsgFlags = gosnmp.AuthPriv
			usm.AuthenticationProtocol = mapAuthProtocol(derefString(target.SNMPCredentials.AuthProtocol))
			usm.AuthenticationPassphrase = authPass
			usm.PrivacyProtocol = mapPrivProtocol(derefString(target.SNMPCredentials.PrivProtocol))
			usm.PrivacyPassphrase = privPass
		case secLevel == "authnopriv" || (secLevel == "" && authPass != ""):
			client.MsgFlags = gosnmp.AuthNoPriv
			usm.AuthenticationProtocol = mapAuthProtocol(derefString(target.SNMPCredentials.AuthProtocol))
			usm.AuthenticationPassphrase = authPass
		default:
			client.MsgFlags = gosnmp.NoAuthNoPriv
		}
		client.SecurityParameters = usm

	default:
		return nil, fmt.Errorf("unsupported snmp_version %q", target.SNMPVersion)
	}

	if err := client.Connect(); err != nil {
		return nil, fmt.Errorf("snmp connect %s:%d: %w", target.IPAddress, port, err)
	}

	return client, nil
}

func mapAuthProtocol(proto string) gosnmp.SnmpV3AuthProtocol {
	switch strings.ToUpper(proto) {
	case "MD5":
		return gosnmp.MD5
	case "SHA256":
		return gosnmp.SHA256
	case "SHA512":
		return gosnmp.SHA512
	default:
		return gosnmp.SHA
	}
}

func mapPrivProtocol(proto string) gosnmp.SnmpV3PrivProtocol {
	switch strings.ToUpper(proto) {
	case "DES":
		return gosnmp.DES
	case "AES192":
		return gosnmp.AES192
	case "AES256":
		return gosnmp.AES256
	default:
		return gosnmp.AES
	}
}

func derefString(ptr *string) string {
	if ptr == nil {
		return ""
	}
	return *ptr
}
