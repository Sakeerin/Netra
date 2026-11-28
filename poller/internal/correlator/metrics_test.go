package correlator

import (
	"testing"
	"time"
)

func TestComputeTrafficDelta_FirstBaselineSkipped(t *testing.T) {
	now := time.Now()
	delta := ComputeTrafficDelta(
		CounterBaseline{HasBaseline: false},
		CounterSample{
			SysUpTimeTick: 100_000,
			SpeedMbps:     10000,
			InOctets:      50_000_000,
			OutOctets:     20_000_000,
			SampledAt:     now,
		},
	)

	if delta.Valid {
		t.Fatalf("expected Valid=false on initial baseline, got true")
	}
	if delta.InBps != 0 || delta.OutBps != 0 || delta.UtilPct != 0 {
		t.Fatalf("expected zero metrics on initial baseline, got %+v", delta)
	}
}

func TestComputeTrafficDelta_Normal10GbpsLink(t *testing.T) {
	t0 := time.Date(2026, 11, 28, 10, 0, 0, 0, time.UTC)
	t1 := t0.Add(60 * time.Second)

	// 3,750,000,000 bytes in 60s = 30,000,000,000 bits / 60s = 500,000,000 bps (500 Mbps = 5% of 10G)
	prev := CounterBaseline{
		HasBaseline:   true,
		SysUpTimeTick: 500_000,
		InOctets:      1_000_000_000,
		OutOctets:     500_000_000,
		InErrors:      2,
		OutErrors:     0,
		SampledAt:     t0,
	}
	curr := CounterSample{
		SysUpTimeTick: 506_000,
		SpeedMbps:     10000,
		InOctets:      4_750_000_000,
		OutOctets:     2_000_000_000, // 1.5 GB in 60s = 200 Mbps
		InErrors:      5,
		OutErrors:     1,
		SampledAt:     t1,
	}

	delta := ComputeTrafficDelta(prev, curr)
	if !delta.Valid {
		t.Fatalf("expected Valid=true, got %+v", delta)
	}
	if delta.InBps != 500_000_000 {
		t.Errorf("expected InBps=500000000, got %d", delta.InBps)
	}
	if delta.OutBps != 200_000_000 {
		t.Errorf("expected OutBps=200000000, got %d", delta.OutBps)
	}
	if delta.UtilPct != 5.0 {
		t.Errorf("expected UtilPct=5.0, got %v", delta.UtilPct)
	}
	if delta.InErrorsDelta != 3 || delta.OutErrorsDelta != 1 {
		t.Errorf("expected error deltas (3, 1), got (%d, %d)", delta.InErrorsDelta, delta.OutErrorsDelta)
	}
}

func TestComputeTrafficDelta_AntiSpikeOnDeviceReboot(t *testing.T) {
	t0 := time.Date(2026, 11, 28, 10, 0, 0, 0, time.UTC)
	t1 := t0.Add(60 * time.Second)

	prev := CounterBaseline{
		HasBaseline:   true,
		SysUpTimeTick: 9_000_000,
		InOctets:      100_000,
		OutOctets:     100_000,
		SampledAt:     t0,
	}
	curr := CounterSample{
		SysUpTimeTick: 4_500, // Device rebooted!
		SpeedMbps:     1000,
		InOctets:      200_000,
		OutOctets:     200_000,
		SampledAt:     t1,
	}

	delta := ComputeTrafficDelta(prev, curr)
	if delta.Valid || !delta.ResetDetected {
		t.Fatalf("expected reboot anti-spike ResetDetected=true & Valid=false, got %+v", delta)
	}
}

func TestComputeTrafficDelta_AntiSpikeOnCounterWrap(t *testing.T) {
	t0 := time.Date(2026, 11, 28, 10, 0, 0, 0, time.UTC)
	t1 := t0.Add(60 * time.Second)

	prev := CounterBaseline{
		HasBaseline:   true,
		SysUpTimeTick: 100_000,
		InOctets:      9_000_000_000,
		OutOctets:     5_000_000_000,
		SampledAt:     t0,
	}
	curr := CounterSample{
		SysUpTimeTick: 106_000,
		SpeedMbps:     1000,
		InOctets:      120_000, // Counter cleared/wrapped
		OutOctets:     5_100_000_000,
		SampledAt:     t1,
	}

	delta := ComputeTrafficDelta(prev, curr)
	if delta.Valid || !delta.ResetDetected {
		t.Fatalf("expected counter wrap ResetDetected=true & Valid=false, got %+v", delta)
	}
}

func TestComputeTrafficDelta_ZeroSpeedSafeAndImpossibleSpikeFiltered(t *testing.T) {
	t0 := time.Date(2026, 11, 28, 10, 0, 0, 0, time.UTC)
	t1 := t0.Add(60 * time.Second)

	prev := CounterBaseline{
		HasBaseline:   true,
		SysUpTimeTick: 100_000,
		InOctets:      1_000,
		OutOctets:     1_000,
		SampledAt:     t0,
	}

	// Zero speed_mbps -> util_pct must be 0 without NaN/Inf
	zeroSpeed := ComputeTrafficDelta(prev, CounterSample{
		SysUpTimeTick: 106_000,
		SpeedMbps:     0,
		InOctets:      601_000,
		OutOctets:     1_000,
		SampledAt:     t1,
	})
	if !zeroSpeed.Valid || zeroSpeed.UtilPct != 0 {
		t.Fatalf("expected Valid=true and UtilPct=0 when SpeedMbps=0, got %+v", zeroSpeed)
	}

	// Bogus firmware jump (>200% of 1Gbps = >2Gbps -> e.g. 50Gbps on a 1G port)
	spike := ComputeTrafficDelta(prev, CounterSample{
		SysUpTimeTick: 106_000,
		SpeedMbps:     1000,
		InOctets:      400_000_000_000,
		OutOctets:     1_000,
		SampledAt:     t1,
	})
	if spike.Valid || !spike.SpikeFiltered {
		t.Fatalf("expected SpikeFiltered=true & Valid=false, got %+v", spike)
	}
}
