package correlator

import (
	"math"
	"time"
)

type CounterBaseline struct {
	HasBaseline   bool
	SysUpTimeTick int64
	InOctets      uint64
	OutOctets     uint64
	InErrors      uint64
	OutErrors     uint64
	SampledAt     time.Time
}

type CounterSample struct {
	SysUpTimeTick int64
	SpeedMbps     int64
	InOctets      uint64
	OutOctets     uint64
	InErrors      uint64
	OutErrors     uint64
	SampledAt     time.Time
}

type TrafficDelta struct {
	Valid          bool
	ResetDetected  bool
	SpikeFiltered  bool
	InBps          int64
	OutBps         int64
	UtilPct        float32
	InErrorsDelta  int32
	OutErrorsDelta int32
}

// ComputeTrafficDelta calculates bandwidth bps, utilization %, and error deltas
// with Netra's Anti-Spike Guard (reboot check, counter wrap/reset check, and wire-speed sanity bound).
func ComputeTrafficDelta(prev CounterBaseline, curr CounterSample) TrafficDelta {
	if !prev.HasBaseline || prev.SampledAt.IsZero() {
		return TrafficDelta{Valid: false}
	}

	deltaSec := curr.SampledAt.Sub(prev.SampledAt).Seconds()
	if deltaSec <= 0 {
		return TrafficDelta{Valid: false}
	}

	// 1. Reboot detection: sysUpTime decreased since previous poll
	if prev.SysUpTimeTick > 0 && curr.SysUpTimeTick > 0 && curr.SysUpTimeTick < prev.SysUpTimeTick {
		return TrafficDelta{
			Valid:         false,
			ResetDetected: true,
		}
	}

	// 2. Counter reset / wrap detection: current 64-bit octets smaller than previous baseline
	if curr.InOctets < prev.InOctets || curr.OutOctets < prev.OutOctets {
		return TrafficDelta{
			Valid:         false,
			ResetDetected: true,
		}
	}

	inDiff := curr.InOctets - prev.InOctets
	outDiff := curr.OutOctets - prev.OutOctets

	inBpsFloat := (float64(inDiff) * 8.0) / deltaSec
	outBpsFloat := (float64(outDiff) * 8.0) / deltaSec
	maxBps := math.Max(inBpsFloat, outBpsFloat)

	// 3. Firmware counter glitch guard: filter impossible >200% line-rate spikes
	if curr.SpeedMbps > 0 {
		lineRateBps := float64(curr.SpeedMbps) * 1_000_000.0
		if maxBps > lineRateBps*2.0 {
			return TrafficDelta{
				Valid:         false,
				SpikeFiltered: true,
			}
		}
	}

	var utilPct float64
	if curr.SpeedMbps > 0 {
		lineRateBps := float64(curr.SpeedMbps) * 1_000_000.0
		utilPct = math.Min(100.0, (maxBps/lineRateBps)*100.0)
	}

	var inErrDelta int32
	if curr.InErrors >= prev.InErrors {
		diff := curr.InErrors - prev.InErrors
		if diff > math.MaxInt32 {
			inErrDelta = math.MaxInt32
		} else {
			inErrDelta = int32(diff)
		}
	}

	var outErrDelta int32
	if curr.OutErrors >= prev.OutErrors {
		diff := curr.OutErrors - prev.OutErrors
		if diff > math.MaxInt32 {
			outErrDelta = math.MaxInt32
		} else {
			outErrDelta = int32(diff)
		}
	}

	return TrafficDelta{
		Valid:          true,
		InBps:          int64(math.Round(inBpsFloat)),
		OutBps:         int64(math.Round(outBpsFloat)),
		UtilPct:        float32(math.Round(utilPct*100) / 100),
		InErrorsDelta:  inErrDelta,
		OutErrorsDelta: outErrDelta,
	}
}
