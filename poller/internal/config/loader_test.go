package config

import (
	"context"
	"net/http"
	"net/http/httptest"
	"testing"
)

func TestTargetLoader_FetchTargets_SendsTokenAndParsesPayload(t *testing.T) {
	expectedToken := "secret_poller_token_123"

	server := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.Header.Get("X-Netra-Poller-Token") != expectedToken {
			w.WriteHeader(http.StatusUnauthorized)
			return
		}
		w.Header().Set("Content-Type", "application/json")
		_, _ = w.Write([]byte(`{
			"poll_interval_sec": 60,
			"topology_interval_sec": 300,
			"targets": [
				{
					"id": 1,
					"name": "Cisco C1300-24XS",
					"ip_address": "10.0.1.200",
					"device_type": "switch",
					"snmp_version": "v2c",
					"snmp_port": 161,
					"snmp_credentials": {
						"community": "public_ro"
					}
				}
			]
		}`))
	}))
	defer server.Close()

	loader := NewTargetLoader(server.URL, expectedToken)
	resp, err := loader.FetchTargets(context.Background())
	if err != nil {
		t.Fatalf("unexpected error: %v", err)
	}
	if len(resp.Targets) != 1 {
		t.Fatalf("expected 1 target, got %d", len(resp.Targets))
	}
	if resp.Targets[0].Name != "Cisco C1300-24XS" {
		t.Errorf("unexpected target name: %s", resp.Targets[0].Name)
	}
	if resp.Targets[0].SNMPCredentials.Community == nil || *resp.Targets[0].SNMPCredentials.Community != "public_ro" {
		t.Errorf("expected decrypted community public_ro")
	}
}
