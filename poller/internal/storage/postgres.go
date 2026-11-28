package storage

import (
	"context"
	"fmt"
	"time"

	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgxpool"
	"github.com/netra-monitoring/poller/internal/correlator"
	"github.com/netra-monitoring/poller/internal/snmp"
)

type PostgresStore struct {
	pool *pgxpool.Pool
}

type PersistedBaseline struct {
	DeviceUptime map[int64]int64
	Interfaces   map[[2]int64]correlator.CounterBaseline // key: [device_id, if_index]
}

type DevicePollOutcome struct {
	DeviceID    int64
	Status      string
	LatencyMs   *float32
	PolledAt    time.Time
	SysInfo     *snmp.SystemInfo
	Interfaces  []InterfacePollOutcome
}

type InterfacePollOutcome struct {
	Sample snmp.InterfaceSample
	Delta  correlator.TrafficDelta
}

type TelemetryDeviceItem struct {
	ID        int64    `json:"id"`
	Status    string   `json:"status"`
	LatencyMs *float32 `json:"latency_ms"`
}

type TelemetryLinkItem struct {
	ID              int64   `json:"id"`
	Status          string  `json:"status"`
	SpeedMbps       int64   `json:"speed_mbps"`
	InBps           int64   `json:"in_bps"`
	OutBps          int64   `json:"out_bps"`
	UtilPct         float32 `json:"util_pct"`
	LagMemberActive int16   `json:"lag_member_active"`
	LagMemberTotal  int16   `json:"lag_member_total"`
}

func NewPostgresStore(ctx context.Context, dsn string) (*PostgresStore, error) {
	cfg, err := pgxpool.ParseConfig(dsn)
	if err != nil {
		return nil, fmt.Errorf("parse postgres config: %w", err)
	}
	cfg.MaxConns = 10
	cfg.MinConns = 2

	pool, err := pgxpool.NewWithConfig(ctx, cfg)
	if err != nil {
		return nil, fmt.Errorf("connect postgres pool: %w", err)
	}
	if err := pool.Ping(ctx); err != nil {
		pool.Close()
		return nil, fmt.Errorf("ping postgres: %w", err)
	}

	return &PostgresStore{pool: pool}, nil
}

func (s *PostgresStore) Close() {
	s.pool.Close()
}

// LoadBaselines seeds the Poller's in-memory counter baselines from PostgreSQL on startup.
func (s *PostgresStore) LoadBaselines(ctx context.Context) (*PersistedBaseline, error) {
	out := &PersistedBaseline{
		DeviceUptime: make(map[int64]int64),
		Interfaces:   make(map[[2]int64]correlator.CounterBaseline),
	}

	devRows, err := s.pool.Query(ctx, `
		SELECT id, COALESCE(sys_uptime_ticks, 0)
		FROM devices
		WHERE is_managed = TRUE
	`)
	if err != nil {
		return nil, fmt.Errorf("query device baselines: %w", err)
	}
	for devRows.Next() {
		var id, uptime int64
		if err := devRows.Scan(&id, &uptime); err == nil {
			out.DeviceUptime[id] = uptime
		}
	}
	devRows.Close()

	ifRows, err := s.pool.Query(ctx, `
		SELECT device_id, if_index, last_in_octets, last_out_octets,
		       COALESCE(last_in_errors, 0), COALESCE(last_out_errors, 0), last_polled_at
		FROM device_interfaces
		WHERE last_in_octets IS NOT NULL AND last_out_octets IS NOT NULL AND last_polled_at IS NOT NULL
	`)
	if err != nil {
		return nil, fmt.Errorf("query interface baselines: %w", err)
	}
	for ifRows.Next() {
		var devID int64
		var ifIdx int64
		var inOct, outOct, inErr, outErr int64
		var polledAt time.Time
		if err := ifRows.Scan(&devID, &ifIdx, &inOct, &outOct, &inErr, &outErr, &polledAt); err == nil && inOct >= 0 && outOct >= 0 {
			out.Interfaces[[2]int64{devID, ifIdx}] = correlator.CounterBaseline{
				HasBaseline:   true,
				SysUpTimeTick: out.DeviceUptime[devID],
				InOctets:      uint64(inOct),
				OutOctets:     uint64(outOct),
				InErrors:      uint64(inErr),
				OutErrors:     uint64(outErr),
				SampledAt:     polledAt,
			}
		}
	}
	ifRows.Close()

	return out, nil
}

// PersistFastLoopBatch saves device statuses, upserts interface counters, and bulk-inserts TimescaleDB metrics.
func (s *PostgresStore) PersistFastLoopBatch(ctx context.Context, outcomes []DevicePollOutcome) ([]TelemetryDeviceItem, []TelemetryLinkItem, error) {
	tx, err := s.pool.Begin(ctx)
	if err != nil {
		return nil, nil, fmt.Errorf("begin fast-loop tx: %w", err)
	}
	defer func() { _ = tx.Rollback(ctx) }()

	telemetryDevices := make([]TelemetryDeviceItem, 0, len(outcomes))
	metricRows := make([][]any, 0, len(outcomes)*16)

	for _, dev := range outcomes {
		telemetryDevices = append(telemetryDevices, TelemetryDeviceItem{
			ID:        dev.DeviceID,
			Status:    dev.Status,
			LatencyMs: dev.LatencyMs,
		})

		if dev.SysInfo != nil {
			_, err = tx.Exec(ctx, `
				UPDATE devices
				SET status = $2,
				    latency_ms = $3,
				    sys_name = COALESCE(NULLIF($4, ''), sys_name),
				    sys_descr = COALESCE(NULLIF($5, ''), sys_descr),
				    sys_object_id = COALESCE(NULLIF($6, ''), sys_object_id),
				    sys_uptime_ticks = $7,
				    last_polled_at = $8,
				    updated_at = NOW()
				WHERE id = $1
			`,
				dev.DeviceID,
				dev.Status,
				dev.LatencyMs,
				dev.SysInfo.SysName,
				dev.SysInfo.SysDescr,
				dev.SysInfo.SysObjectID,
				dev.SysInfo.SysUpTimeTicks,
				dev.PolledAt,
			)
		} else {
			_, err = tx.Exec(ctx, `
				UPDATE devices
				SET status = $2,
				    latency_ms = $3,
				    last_polled_at = $4,
				    updated_at = NOW()
				WHERE id = $1
			`,
				dev.DeviceID,
				dev.Status,
				dev.LatencyMs,
				dev.PolledAt,
			)
		}
		if err != nil {
			return nil, nil, fmt.Errorf("update device %d: %w", dev.DeviceID, err)
		}

		for _, iface := range dev.Interfaces {
			var macParam any
			if iface.Sample.MACAddress != "" {
				macParam = iface.Sample.MACAddress
			}

			var interfaceID int64
			err = tx.QueryRow(ctx, `
				INSERT INTO device_interfaces (
					device_id, if_index, if_name, if_alias, if_type, mac_address,
					speed_mbps, admin_status, oper_status, lag_master_if_index,
					last_in_octets, last_out_octets, last_in_errors, last_out_errors,
					last_in_bps, last_out_bps, last_util_pct, last_polled_at
				) VALUES (
					$1, $2, $3, NULLIF($4, ''), $5, $6,
					$7, $8, $9, $10,
					$11, $12, $13, $14,
					$15, $16, $17, $18
				)
				ON CONFLICT (device_id, if_index) DO UPDATE SET
					if_name = EXCLUDED.if_name,
					if_alias = COALESCE(EXCLUDED.if_alias, device_interfaces.if_alias),
					if_type = EXCLUDED.if_type,
					mac_address = COALESCE(EXCLUDED.mac_address, device_interfaces.mac_address),
					speed_mbps = EXCLUDED.speed_mbps,
					admin_status = EXCLUDED.admin_status,
					oper_status = EXCLUDED.oper_status,
					lag_master_if_index = EXCLUDED.lag_master_if_index,
					last_in_octets = EXCLUDED.last_in_octets,
					last_out_octets = EXCLUDED.last_out_octets,
					last_in_errors = EXCLUDED.last_in_errors,
					last_out_errors = EXCLUDED.last_out_errors,
					last_in_bps = CASE WHEN $19 THEN EXCLUDED.last_in_bps ELSE device_interfaces.last_in_bps END,
					last_out_bps = CASE WHEN $19 THEN EXCLUDED.last_out_bps ELSE device_interfaces.last_out_bps END,
					last_util_pct = CASE WHEN $19 THEN EXCLUDED.last_util_pct ELSE device_interfaces.last_util_pct END,
					last_polled_at = EXCLUDED.last_polled_at
				RETURNING id
			`,
				dev.DeviceID,
				iface.Sample.IfIndex,
				iface.Sample.IfName,
				iface.Sample.IfAlias,
				iface.Sample.IfType,
				macParam,
				iface.Sample.SpeedMbps,
				iface.Sample.AdminStatus,
				iface.Sample.OperStatus,
				iface.Sample.LagMasterIfIndex,
				clampInt64(iface.Sample.InOctets),
				clampInt64(iface.Sample.OutOctets),
				clampInt64(iface.Sample.InErrors),
				clampInt64(iface.Sample.OutErrors),
				iface.Delta.InBps,
				iface.Delta.OutBps,
				iface.Delta.UtilPct,
				dev.PolledAt,
				iface.Delta.Valid,
			).Scan(&interfaceID)
			if err != nil {
				return nil, nil, fmt.Errorf("upsert interface %s on device %d: %w", iface.Sample.IfName, dev.DeviceID, err)
			}

			if iface.Delta.Valid {
				metricRows = append(metricRows, []any{
					dev.PolledAt,
					interfaceID,
					dev.DeviceID,
					iface.Delta.InBps,
					iface.Delta.OutBps,
					iface.Delta.UtilPct,
					iface.Delta.InErrorsDelta,
					iface.Delta.OutErrorsDelta,
					iface.Sample.OperStatus,
				})
			}
		}
	}

	// Bulk-insert into TimescaleDB hypertable via PostgreSQL COPY protocol
	if len(metricRows) > 0 {
		_, err = tx.CopyFrom(
			ctx,
			pgx.Identifier{"interface_metrics"},
			[]string{
				"time",
				"interface_id",
				"device_id",
				"in_bps",
				"out_bps",
				"util_pct",
				"in_errors_delta",
				"out_errors_delta",
				"oper_status",
			},
			pgx.CopyFromRows(metricRows),
		)
		if err != nil {
			return nil, nil, fmt.Errorf("copy interface_metrics to timescaledb: %w", err)
		}
	}

	// Refresh topology_links live status based on latest device/interface health
	_, err = tx.Exec(ctx, `
		UPDATE topology_links tl
		SET status = CASE
		        WHEN tl.status = 'stale' THEN 'stale'
		        WHEN sd.status = 'down' OR dd.status = 'down' THEN 'down'
		        WHEN si.id IS NOT NULL AND si.oper_status <> 1 THEN 'down'
		        WHEN di.id IS NOT NULL AND di.oper_status <> 1 THEN 'down'
		        WHEN tl.is_lag = TRUE AND tl.lag_member_active > 0 AND tl.lag_member_active < tl.lag_member_total THEN 'lag_partial'
		        WHEN COALESCE(si.last_util_pct, 0) >= 70 OR COALESCE(di.last_util_pct, 0) >= 70 THEN 'high_util'
		        ELSE 'up'
		    END,
		    updated_at = NOW()
		FROM devices sd
		JOIN devices dd ON TRUE
		LEFT JOIN device_interfaces si ON si.id = tl.src_interface_id
		LEFT JOIN device_interfaces di ON di.id = tl.dst_interface_id
		WHERE tl.src_device_id = sd.id
		  AND tl.dst_device_id = dd.id
	`)
	if err != nil {
		return nil, nil, fmt.Errorf("sync topology_links status: %w", err)
	}

	linkRows, err := tx.Query(ctx, `
		SELECT tl.id, tl.status, tl.speed_mbps,
		       COALESCE(si.last_in_bps, 0),
		       COALESCE(si.last_out_bps, 0),
		       COALESCE(si.last_util_pct, 0),
		       tl.lag_member_active,
		       tl.lag_member_total
		FROM topology_links tl
		LEFT JOIN device_interfaces si ON si.id = tl.src_interface_id
		ORDER BY tl.id
	`)
	if err != nil {
		return nil, nil, fmt.Errorf("query updated topology_links: %w", err)
	}

	var telemetryLinks []TelemetryLinkItem
	for linkRows.Next() {
		var item TelemetryLinkItem
		if err := linkRows.Scan(
			&item.ID,
			&item.Status,
			&item.SpeedMbps,
			&item.InBps,
			&item.OutBps,
			&item.UtilPct,
			&item.LagMemberActive,
			&item.LagMemberTotal,
		); err == nil {
			telemetryLinks = append(telemetryLinks, item)
		}
	}
	linkRows.Close()

	if err := tx.Commit(ctx); err != nil {
		return nil, nil, fmt.Errorf("commit fast-loop tx: %w", err)
	}

	return telemetryDevices, telemetryLinks, nil
}

func clampInt64(val uint64) int64 {
	const maxInt64 = uint64(1<<63 - 1)
	if val > maxInt64 {
		return int64(maxInt64)
	}
	return int64(val)
}
