package main

import (
	"context"
	"log/slog"
	"os"
	"os/signal"
	"sync"
	"syscall"
	"time"

	"github.com/netra-monitoring/poller/internal/config"
	"github.com/netra-monitoring/poller/internal/correlator"
	"github.com/netra-monitoring/poller/internal/ping"
	"github.com/netra-monitoring/poller/internal/snmp"
	"github.com/netra-monitoring/poller/internal/storage"
)

type PollerEngine struct {
	cfg          config.Config
	logger       *slog.Logger
	loader       *config.TargetLoader
	db           *storage.PostgresStore
	bus          *storage.RedisBus

	mu           sync.RWMutex
	targets      []config.DeviceTarget
	baselines    map[[2]int64]correlator.CounterBaseline
	missedPings  map[int64]int
}

func main() {
	logger := slog.New(slog.NewJSONHandler(os.Stdout, &slog.HandlerOptions{
		Level: slog.LevelInfo,
	}))
	slog.SetDefault(logger)

	cfg := config.LoadFromEnv()
	logger.Info("starting Netra Go Poller daemon",
		"api_url", cfg.PollerAPIURL,
		"poll_interval", cfg.PollInterval.String(),
		"worker_concurrency", cfg.WorkerConcurrency,
	)

	ctx, stop := signal.NotifyContext(context.Background(), os.Interrupt, syscall.SIGTERM)
	defer stop()

	db, err := connectPostgresWithRetry(ctx, cfg.PostgresDSN(), logger)
	if err != nil {
		logger.Error("failed to connect PostgreSQL", "error", err)
		os.Exit(1)
	}
	defer db.Close()

	bus, err := connectRedisWithRetry(ctx, cfg, logger)
	if err != nil {
		logger.Error("failed to connect Redis", "error", err)
		os.Exit(1)
	}
	defer bus.Close()

	engine := &PollerEngine{
		cfg:         cfg,
		logger:      logger,
		loader:      config.NewTargetLoader(cfg.PollerAPIURL, cfg.PollerToken),
		db:          db,
		bus:         bus,
		baselines:   make(map[[2]int64]correlator.CounterBaseline),
		missedPings: make(map[int64]int),
	}

	if seeded, err := db.LoadBaselines(ctx); err != nil {
		logger.Warn("could not preload counter baselines from DB", "error", err)
	} else {
		engine.baselines = seeded.Interfaces
		logger.Info("loaded interface baselines from PostgreSQL", "count", len(seeded.Interfaces))
	}

	// Initial target load (with retry while netra-web boots)
	engine.refreshTargetsWithRetry(ctx)

	// React immediately when Admin modifies devices in Laravel UI
	reloadTrigger := make(chan struct{}, 1)
	bus.SubscribeConfigReload(ctx, func() {
		select {
		case reloadTrigger <- struct{}{}:
		default:
		}
	})

	// Run initial Fast Telemetry & Slow Topology Discovery cycles upon boot
	engine.runFastTelemetryCycle(ctx)
	engine.runSlowTopologyCycle(ctx)

	fastTicker := time.NewTicker(cfg.PollInterval)
	defer fastTicker.Stop()

	slowTicker := time.NewTicker(cfg.TopologyInterval)
	defer slowTicker.Stop()

	configTicker := time.NewTicker(cfg.ConfigRefreshInterval)
	defer configTicker.Stop()

	for {
		select {
		case <-ctx.Done():
			logger.Info("shutting down Netra Poller gracefully")
			return
		case <-reloadTrigger:
			logger.Info("received netra:config_reload signal from Redis")
			if engine.refreshTargets(ctx) {
				engine.runFastTelemetryCycle(ctx)
			}
		case <-configTicker.C:
			engine.refreshTargets(ctx)
		case <-fastTicker.C:
			engine.runFastTelemetryCycle(ctx)
		case <-slowTicker.C:
			engine.runSlowTopologyCycle(ctx)
		}
	}
}

func (e *PollerEngine) refreshTargetsWithRetry(ctx context.Context) {
	for attempt := 1; attempt <= 10; attempt++ {
		if e.refreshTargets(ctx) {
			return
		}
		select {
		case <-ctx.Done():
			return
		case <-time.After(3 * time.Second):
		}
	}
}

func (e *PollerEngine) refreshTargets(ctx context.Context) bool {
	resp, err := e.loader.FetchTargets(ctx)
	if err != nil {
		e.logger.Warn("failed to fetch targets from Laravel Internal API", "error", err)
		return false
	}

	e.mu.Lock()
	e.targets = resp.Targets
	e.mu.Unlock()

	e.logger.Info("refreshed monitored targets in RAM", "target_count", len(resp.Targets))
	return true
}

func (e *PollerEngine) runFastTelemetryCycle(ctx context.Context) {
	e.mu.RLock()
	targets := make([]config.DeviceTarget, len(e.targets))
	copy(targets, e.targets)
	e.mu.RUnlock()

	if len(targets) == 0 {
		e.logger.Info("fast loop skipped: 0 managed targets configured")
		return
	}

	cycleStart := time.Now()
	jobs := make(chan config.DeviceTarget, len(targets))
	results := make(chan storage.DevicePollOutcome, len(targets))

	workerCount := e.cfg.WorkerConcurrency
	if workerCount <= 0 {
		workerCount = 15
	}
	if workerCount > len(targets) {
		workerCount = len(targets)
	}

	var wg sync.WaitGroup
	for w := 0; w < workerCount; w++ {
		wg.Add(1)
		go func() {
			defer wg.Done()
			for target := range jobs {
				if ctx.Err() != nil {
					return
				}
				results <- e.pollSingleDevice(ctx, target)
			}
		}()
	}

	for _, t := range targets {
		jobs <- t
	}
	close(jobs)

	wg.Wait()
	close(results)

	outcomes := make([]storage.DevicePollOutcome, 0, len(targets))
	upCount, downCount, ifaceCount := 0, 0, 0
	for res := range results {
		if res.Status == "up" || res.Status == "warning" {
			upCount++
		} else {
			downCount++
		}
		ifaceCount += len(res.Interfaces)
		outcomes = append(outcomes, res)
	}

	telDevices, telLinks, err := e.db.PersistFastLoopBatch(ctx, outcomes)
	if err != nil {
		e.logger.Error("failed to persist fast-loop batch to TimescaleDB", "error", err)
		return
	}

	if err := e.bus.PublishTelemetry(ctx, telDevices, telLinks); err != nil {
		e.logger.Warn("failed to publish netra:telemetry to Redis", "error", err)
	}

	e.logger.Info("completed fast telemetry cycle",
		"devices_total", len(outcomes),
		"devices_up", upCount,
		"devices_down", downCount,
		"interfaces_polled", ifaceCount,
		"duration_ms", time.Since(cycleStart).Milliseconds(),
	)
}

func (e *PollerEngine) pollSingleDevice(ctx context.Context, target config.DeviceTarget) storage.DevicePollOutcome {
	polledAt := time.Now().UTC()
	pingRes := ping.ProbeHost(ctx, target.IPAddress)

	outcome := storage.DevicePollOutcome{
		DeviceID: target.ID,
		PolledAt: polledAt,
	}

	if pingRes.Reachable {
		lat := pingRes.LatencyMs
		outcome.LatencyMs = &lat
		outcome.Status = "up"

		e.mu.Lock()
		e.missedPings[target.ID] = 0
		e.mu.Unlock()
	} else {
		e.mu.Lock()
		e.missedPings[target.ID]++
		missed := e.missedPings[target.ID]
		e.mu.Unlock()

		// Spec 9.1: 2 consecutive missed polls => down; 1st miss => warning (anti-flap)
		if missed >= 2 {
			outcome.Status = "down"
		} else {
			outcome.Status = "warning"
		}
	}

	// Skip SNMP if ICMP-only or completely unreachable
	if target.SNMPVersion == "none" || target.SNMPVersion == "" {
		return outcome
	}

	snmpCtx, cancel := context.WithTimeout(ctx, 10*time.Second)
	defer cancel()

	session, err := snmp.NewSession(snmpCtx, target)
	if err != nil {
		return outcome
	}
	defer session.Conn.Close()

	sysInfo, err := snmp.FetchSystemInfo(session)
	if err != nil {
		// SNMP failed even though ICMP might have succeeded
		if !pingRes.Reachable {
			return outcome
		}
		outcome.Status = "warning"
		return outcome
	}

	// Device responded to SNMP -> definitely reachable even if ICMP is firewalled
	if !pingRes.Reachable {
		outcome.Status = "up"
		e.mu.Lock()
		e.missedPings[target.ID] = 0
		e.mu.Unlock()
	}
	outcome.SysInfo = sysInfo

	samples, err := snmp.FetchInterfaces(session)
	if err != nil {
		e.logger.Debug("snmp interface walk failed", "device", target.Name, "ip", target.IPAddress, "error", err)
		return outcome
	}

	ifOutcomes := make([]storage.InterfacePollOutcome, 0, len(samples))
	for _, sample := range samples {
		key := [2]int64{target.ID, int64(sample.IfIndex)}

		e.mu.RLock()
		prev := e.baselines[key]
		e.mu.RUnlock()

		currSample := correlator.CounterSample{
			SysUpTimeTick: sysInfo.SysUpTimeTicks,
			SpeedMbps:     sample.SpeedMbps,
			InOctets:      sample.InOctets,
			OutOctets:     sample.OutOctets,
			InErrors:      sample.InErrors,
			OutErrors:     sample.OutErrors,
			SampledAt:     polledAt,
		}

		delta := correlator.ComputeTrafficDelta(prev, currSample)

		// Update baseline in RAM (including re-baselining after reboot or spike)
		e.mu.Lock()
		e.baselines[key] = correlator.CounterBaseline{
			HasBaseline:   true,
			SysUpTimeTick: sysInfo.SysUpTimeTicks,
			InOctets:      sample.InOctets,
			OutOctets:     sample.OutOctets,
			InErrors:      sample.InErrors,
			OutErrors:     sample.OutErrors,
			SampledAt:     polledAt,
		}
		e.mu.Unlock()

		ifOutcomes = append(ifOutcomes, storage.InterfacePollOutcome{
			Sample: sample,
			Delta:  delta,
		})
	}

	outcome.Interfaces = ifOutcomes
	return outcome
}

type slowDeviceScan struct {
	deviceID  int64
	scannedOK bool
	neighbors []snmp.NeighborRecord
	fdb       []snmp.FDBEntry
	arp       []snmp.ARPEntry
}

func (e *PollerEngine) runSlowTopologyCycle(ctx context.Context) {
	e.mu.RLock()
	targets := make([]config.DeviceTarget, len(e.targets))
	copy(targets, e.targets)
	e.mu.RUnlock()

	if len(targets) == 0 {
		return
	}

	cycleStart := time.Now()
	jobs := make(chan config.DeviceTarget, len(targets))
	results := make(chan slowDeviceScan, len(targets))

	workerCount := e.cfg.WorkerConcurrency
	if workerCount <= 0 {
		workerCount = 15
	}
	if workerCount > len(targets) {
		workerCount = len(targets)
	}

	var wg sync.WaitGroup
	for w := 0; w < workerCount; w++ {
		wg.Add(1)
		go func() {
			defer wg.Done()
			for target := range jobs {
				if ctx.Err() != nil {
					return
				}
				results <- e.scanDeviceTopology(ctx, target)
			}
		}()
	}

	for _, t := range targets {
		jobs <- t
	}
	close(jobs)

	wg.Wait()
	close(results)

	neighborsByDev := make(map[int64][]snmp.NeighborRecord)
	fdbByDev := make(map[int64][]snmp.FDBEntry)
	var allARP []snmp.ARPEntry
	var scannedIDs []int64

	for scan := range results {
		if !scan.scannedOK {
			continue
		}
		scannedIDs = append(scannedIDs, scan.deviceID)
		if len(scan.neighbors) > 0 {
			neighborsByDev[scan.deviceID] = scan.neighbors
		}
		if len(scan.fdb) > 0 {
			fdbByDev[scan.deviceID] = scan.fdb
		}
		if len(scan.arp) > 0 {
			allARP = append(allARP, scan.arp...)
		}
	}

	if len(scannedIDs) == 0 {
		e.logger.Info("slow topology loop skipped correlation: 0 SNMP-reachable devices in cycle")
		return
	}

	knownDevices, knownInterfaces, err := e.db.LoadTopologyInventory(ctx)
	if err != nil {
		e.logger.Error("failed to load topology inventory from PostgreSQL", "error", err)
		return
	}

	corrResult := correlator.Correlate(correlator.Snapshot{
		Devices:    knownDevices,
		Interfaces: knownInterfaces,
		Neighbors:  neighborsByDev,
		FDB:        fdbByDev,
		ARP:        allARP,
	})

	linksSaved, err := e.db.PersistSlowLoopTopology(ctx, corrResult, scannedIDs)
	if err != nil {
		e.logger.Error("failed to persist slow-loop topology", "error", err)
		return
	}

	if err := e.bus.PublishTopologyChanged(ctx, linksSaved, len(corrResult.ExternalDevices)); err != nil {
		e.logger.Warn("failed to publish netra:topology event", "error", err)
	}

	e.logger.Info("completed slow topology discovery cycle",
		"devices_scanned", len(scannedIDs),
		"links_correlated", linksSaved,
		"external_neighbors", len(corrResult.ExternalDevices),
		"mac_arp_entries", len(corrResult.ResolvedMacArp),
		"duration_ms", time.Since(cycleStart).Milliseconds(),
	)
}

func (e *PollerEngine) scanDeviceTopology(ctx context.Context, target config.DeviceTarget) slowDeviceScan {
	out := slowDeviceScan{deviceID: target.ID}
	if target.SNMPVersion == "none" || target.SNMPVersion == "" {
		return out
	}

	snmpCtx, cancel := context.WithTimeout(ctx, 20*time.Second)
	defer cancel()

	session, err := snmp.NewSession(snmpCtx, target)
	if err != nil {
		return out
	}
	defer session.Conn.Close()

	// Verify SNMP reachability first
	if _, err := snmp.FetchSystemInfo(session); err != nil {
		return out
	}
	out.scannedOK = true

	localIfs, _ := snmp.FetchInterfaces(session)
	if neighbors, err := snmp.FetchNeighbors(session, localIfs); err == nil {
		out.neighbors = neighbors
	}

	// Only switches/routers/firewalls typically hold Bridge FDB or L3 ARP tables
	switch target.DeviceType {
	case "switch", "router", "firewall", "unknown":
		if fdb, err := snmp.FetchFDBTable(session); err == nil {
			out.fdb = fdb
		}
		if arp, err := snmp.FetchARPTable(session); err == nil {
			out.arp = arp
		}
	}

	return out
}

func connectPostgresWithRetry(ctx context.Context, dsn string, logger *slog.Logger) (*storage.PostgresStore, error) {
	var lastErr error
	for i := 1; i <= 15; i++ {
		db, err := storage.NewPostgresStore(ctx, dsn)
		if err == nil {
			return db, nil
		}
		lastErr = err
		logger.Warn("waiting for PostgreSQL...", "attempt", i, "error", err)
		select {
		case <-ctx.Done():
			return nil, ctx.Err()
		case <-time.After(2 * time.Second):
		}
	}
	return nil, lastErr
}

func connectRedisWithRetry(ctx context.Context, cfg config.Config, logger *slog.Logger) (*storage.RedisBus, error) {
	var lastErr error
	for i := 1; i <= 15; i++ {
		bus, err := storage.NewRedisBus(ctx, cfg.RedisHost, cfg.RedisPort, cfg.RedisPassword, cfg.RedisPrefix)
		if err == nil {
			return bus, nil
		}
		lastErr = err
		logger.Warn("waiting for Redis...", "attempt", i, "error", err)
		select {
		case <-ctx.Done():
			return nil, ctx.Err()
		case <-time.After(2 * time.Second):
		}
	}
	return nil, lastErr
}
