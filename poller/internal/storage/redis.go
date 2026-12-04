package storage

import (
	"context"
	"encoding/json"
	"fmt"
	"time"

	"github.com/redis/go-redis/v9"
)

const (
	ChannelTelemetry    = "netra:telemetry"
	ChannelTopology     = "netra:topology"
	ChannelConfigReload = "netra:config_reload"
)

type TelemetryPayload struct {
	Timestamp string                `json:"timestamp"`
	Devices   []TelemetryDeviceItem `json:"devices"`
	Links     []TelemetryLinkItem   `json:"links"`
}

type TopologyChangedPayload struct {
	Timestamp       string `json:"timestamp"`
	LinksTotal      int    `json:"links_total"`
	ExternalDevices int    `json:"external_devices"`
}

type RedisBus struct {
	client *redis.Client
	prefix string
}

func NewRedisBus(ctx context.Context, host string, port int, password, prefix string) (*RedisBus, error) {
	client := redis.NewClient(&redis.Options{
		Addr:     fmt.Sprintf("%s:%d", host, port),
		Password: password,
		DB:       0,
	})

	if err := client.Ping(ctx).Err(); err != nil {
		_ = client.Close()
		return nil, fmt.Errorf("ping redis %s:%d: %w", host, port, err)
	}

	return &RedisBus{
		client: client,
		prefix: prefix,
	}, nil
}

func (b *RedisBus) Close() error {
	return b.client.Close()
}

func (b *RedisBus) PublishTelemetry(ctx context.Context, devices []TelemetryDeviceItem, links []TelemetryLinkItem) error {
	if links == nil {
		links = []TelemetryLinkItem{}
	}
	payload := TelemetryPayload{
		Timestamp: time.Now().UTC().Format(time.RFC3339),
		Devices:   devices,
		Links:     links,
	}

	raw, err := json.Marshal(payload)
	if err != nil {
		return fmt.Errorf("marshal telemetry payload: %w", err)
	}

	return b.client.Publish(ctx, ChannelTelemetry, raw).Err()
}

func (b *RedisBus) PublishTopologyChanged(ctx context.Context, linksTotal, externalDevices int) error {
	payload := TopologyChangedPayload{
		Timestamp:       time.Now().UTC().Format(time.RFC3339),
		LinksTotal:      linksTotal,
		ExternalDevices: externalDevices,
	}
	raw, err := json.Marshal(payload)
	if err != nil {
		return fmt.Errorf("marshal topology event: %w", err)
	}
	return b.client.Publish(ctx, ChannelTopology, raw).Err()
}

// SubscribeConfigReload listens for config reload signals emitted by Laravel DeviceController.
func (b *RedisBus) SubscribeConfigReload(ctx context.Context, onReload func()) {
	channels := []string{ChannelConfigReload}
	if b.prefix != "" {
		channels = append(channels, b.prefix+ChannelConfigReload)
	}

	pubsub := b.client.Subscribe(ctx, channels...)
	go func() {
		defer pubsub.Close()
		ch := pubsub.Channel()
		for {
			select {
			case <-ctx.Done():
				return
			case _, ok := <-ch:
				if !ok {
					return
				}
				onReload()
			}
		}
	}()
}
