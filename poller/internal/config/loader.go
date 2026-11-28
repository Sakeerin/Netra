package config

import (
	"context"
	"encoding/json"
	"fmt"
	"net/http"
	"os"
	"strconv"
	"time"
)

type Config struct {
	PollerAPIURL          string
	PollerToken           string
	DBHost                string
	DBPort                int
	DBName                string
	DBUser                string
	DBPassword            string
	RedisHost             string
	RedisPort             int
	RedisPassword         string
	RedisPrefix           string
	PollInterval          time.Duration
	TopologyInterval      time.Duration
	ConfigRefreshInterval time.Duration
	WorkerConcurrency     int
}

type SNMPCredentials struct {
	Community      *string `json:"community"`
	Username       *string `json:"username"`
	SecurityLevel  *string `json:"security_level"`
	AuthProtocol   *string `json:"auth_protocol"`
	AuthPassphrase *string `json:"auth_passphrase"`
	PrivProtocol   *string `json:"priv_protocol"`
	PrivPassphrase *string `json:"priv_passphrase"`
}

type DeviceTarget struct {
	ID              int64           `json:"id"`
	Name            string          `json:"name"`
	IPAddress       string          `json:"ip_address"`
	DeviceType      string          `json:"device_type"`
	SNMPVersion     string          `json:"snmp_version"`
	SNMPPort        uint16          `json:"snmp_port"`
	SNMPCredentials SNMPCredentials `json:"snmp_credentials"`
}

type TargetsResponse struct {
	PollIntervalSec     int            `json:"poll_interval_sec"`
	TopologyIntervalSec int            `json:"topology_interval_sec"`
	Targets             []DeviceTarget `json:"targets"`
}

func LoadFromEnv() Config {
	return Config{
		PollerAPIURL:          envOrDefault("POLLER_API_URL", "http://netra-web:8000/api/internal/poller/targets"),
		PollerToken:           envOrDefault("NETRA_POLLER_TOKEN", ""),
		DBHost:                envOrDefault("DB_HOST", "netra-db"),
		DBPort:                envIntOrDefault("DB_PORT", 5432),
		DBName:                envOrDefault("DB_DATABASE", "netra"),
		DBUser:                envOrDefault("DB_USERNAME", "netra"),
		DBPassword:            envOrDefault("DB_PASSWORD", "secret_password"),
		RedisHost:             envOrDefault("REDIS_HOST", "netra-redis"),
		RedisPort:             envIntOrDefault("REDIS_PORT", 6379),
		RedisPassword:         envOrDefault("REDIS_PASSWORD", ""),
		RedisPrefix:           envOrDefault("REDIS_PREFIX", "netra:"),
		PollInterval:          envDurationOrDefault("POLLER_POLL_INTERVAL", 60*time.Second),
		TopologyInterval:      envDurationOrDefault("POLLER_TOPOLOGY_INTERVAL", 300*time.Second),
		ConfigRefreshInterval: envDurationOrDefault("POLLER_CONFIG_REFRESH_INTERVAL", 120*time.Second),
		WorkerConcurrency:     envIntOrDefault("POLLER_WORKER_CONCURRENCY", 15),
	}
}

func (c Config) PostgresDSN() string {
	return fmt.Sprintf(
		"postgres://%s:%s@%s:%d/%s?sslmode=disable",
		c.DBUser, c.DBPassword, c.DBHost, c.DBPort, c.DBName,
	)
}

type TargetLoader struct {
	apiURL     string
	token      string
	httpClient *http.Client
}

func NewTargetLoader(apiURL, token string) *TargetLoader {
	return &TargetLoader{
		apiURL: apiURL,
		token:  token,
		httpClient: &http.Client{
			Timeout: 10 * time.Second,
		},
	}
}

func (l *TargetLoader) FetchTargets(ctx context.Context) (*TargetsResponse, error) {
	req, err := http.NewRequestWithContext(ctx, http.MethodGet, l.apiURL, nil)
	if err != nil {
		return nil, fmt.Errorf("build poller targets request: %w", err)
	}

	req.Header.Set("Accept", "application/json")
	req.Header.Set("X-Netra-Poller-Token", l.token)

	resp, err := l.httpClient.Do(req)
	if err != nil {
		return nil, fmt.Errorf("fetch poller targets from %s: %w", l.apiURL, err)
	}
	defer resp.Body.Close()

	if resp.StatusCode != http.StatusOK {
		return nil, fmt.Errorf("poller targets API returned unexpected HTTP %d", resp.StatusCode)
	}

	var payload TargetsResponse
	if err := json.NewDecoder(resp.Body).Decode(&payload); err != nil {
		return nil, fmt.Errorf("decode poller targets JSON: %w", err)
	}

	return &payload, nil
}

func envOrDefault(key, fallback string) string {
	val := os.Getenv(key)
	if val == "" || val == "null" {
		return fallback
	}
	return val
}

func envIntOrDefault(key string, fallback int) int {
	val := os.Getenv(key)
	if val == "" {
		return fallback
	}
	parsed, err := strconv.Atoi(val)
	if err != nil || parsed <= 0 {
		return fallback
	}
	return parsed
}

func envDurationOrDefault(key string, fallback time.Duration) time.Duration {
	val := os.Getenv(key)
	if val == "" {
		return fallback
	}
	if d, err := time.ParseDuration(val); err == nil && d > 0 {
		return d
	}
	if sec, err := strconv.Atoi(val); err == nil && sec > 0 {
		return time.Duration(sec) * time.Second
	}
	return fallback
}
