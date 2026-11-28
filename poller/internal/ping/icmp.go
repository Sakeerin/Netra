package ping

import (
	"context"
	"runtime"
	"time"

	probing "github.com/prometheus-community/pro-bing"
)

type Result struct {
	Reachable  bool
	LatencyMs  float32
	PacketLoss float64
}

// ProbeHost sends 2 ICMP Echo requests within a 1.8s timeout.
// Uses CAP_NET_RAW privileged ICMP socket first, falling back to unprivileged UDP ICMP if needed.
func ProbeHost(ctx context.Context, ipAddress string) Result {
	if ipAddress == "" {
		return Result{Reachable: false}
	}

	res, err := runPing(ctx, ipAddress, true)
	if err != nil && runtime.GOOS != "windows" {
		res, err = runPing(ctx, ipAddress, false)
	}
	if err != nil {
		return Result{Reachable: false, PacketLoss: 100}
	}

	return res
}

func runPing(ctx context.Context, ipAddress string, privileged bool) (Result, error) {
	pinger, err := probing.NewPinger(ipAddress)
	if err != nil {
		return Result{}, err
	}

	pinger.Count = 2
	pinger.Interval = 250 * time.Millisecond
	pinger.Timeout = 1800 * time.Millisecond
	pinger.SetPrivileged(privileged)

	done := make(chan error, 1)
	go func() {
		done <- pinger.Run()
	}()

	select {
	case <-ctx.Done():
		pinger.Stop()
		return Result{}, ctx.Err()
	case runErr := <-done:
		if runErr != nil {
			return Result{}, runErr
		}
	}

	stats := pinger.Statistics()
	if stats.PacketsRecv == 0 {
		return Result{
			Reachable:  false,
			PacketLoss: stats.PacketLoss,
		}, nil
	}

	latencyMs := float32(stats.AvgRtt.Microseconds()) / 1000.0
	return Result{
		Reachable:  true,
		LatencyMs:  latencyMs,
		PacketLoss: stats.PacketLoss,
	}, nil
}
