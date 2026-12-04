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

// LoadTopologyInventory loads all devices and interfaces from PostgreSQL for Slow-Loop Correlation.
func (s *PostgresStore) LoadTopologyInventory(ctx context.Context) ([]correlator.KnownDevice, []correlator.KnownInterface, error) {
	devRows, err := s.pool.Query(ctx, `
		SELECT id, name, COALESCE(sys_name, ''), COALESCE(HOST(ip_address), ''),
		       COALESCE(mac_address::text, ''), device_type, status, is_managed
		FROM devices
		ORDER BY id
	`)
	if err != nil {
		return nil, nil, fmt.Errorf("query devices for topology: %w", err)
	}
	var devices []correlator.KnownDevice
	for devRows.Next() {
		var d correlator.KnownDevice
		if err := devRows.Scan(&d.ID, &d.Name, &d.SysName, &d.IPAddress, &d.MACAddress, &d.DeviceType, &d.Status, &d.IsManaged); err == nil {
			devices = append(devices, d)
		}
	}
	devRows.Close()

	ifRows, err := s.pool.Query(ctx, `
		SELECT id, device_id, if_index, if_name, COALESCE(mac_address::text, ''),
		       speed_mbps, oper_status, lag_master_if_index, COALESCE(last_util_pct, 0)
		FROM device_interfaces
		ORDER BY device_id, if_index
	`)
	if err != nil {
		return nil, nil, fmt.Errorf("query interfaces for topology: %w", err)
	}
	var interfaces []correlator.KnownInterface
	for ifRows.Next() {
		var iface correlator.KnownInterface
		if err := ifRows.Scan(
			&iface.ID, &iface.DeviceID, &iface.IfIndex, &iface.IfName, &iface.MACAddress,
			&iface.SpeedMbps, &iface.OperStatus, &iface.LagMasterIfIndex, &iface.UtilPct,
		); err == nil {
			interfaces = append(interfaces, iface)
		}
	}
	ifRows.Close()

	return devices, interfaces, nil
}

// PersistSlowLoopTopology upserts external LLDP devices, MAC/ARP entries, uplink flags, and topology_links.
func (s *PostgresStore) PersistSlowLoopTopology(
	ctx context.Context,
	result correlator.CorrelationResult,
	scannedDeviceIDs []int64,
) (int, error) {
	if len(scannedDeviceIDs) == 0 {
		return 0, nil
	}

	tx, err := s.pool.Begin(ctx)
	if err != nil {
		return 0, fmt.Errorf("begin slow-loop tx: %w", err)
	}
	defer func() { _ = tx.Rollback(ctx) }()

	// 1. Upsert External Unmanaged LLDP/CDP Neighbors
	extIDByKey := make(map[string]int64, len(result.ExternalDevices))
	for _, ext := range result.ExternalDevices {
		var ipParam, macParam any
		if ext.IPAddress != "" {
			ipParam = ext.IPAddress
		}
		if ext.MACAddress != "" {
			macParam = ext.MACAddress
		}

		var devID int64
		if ext.IPAddress != "" {
			err = tx.QueryRow(ctx, `
				INSERT INTO devices (name, sys_name, sys_descr, ip_address, mac_address, device_type, is_managed, snmp_version, status, last_polled_at)
				VALUES ($1, NULLIF($2, ''), NULLIF($3, ''), $4::inet, $5::macaddr, $6, FALSE, 'none', 'up', NOW())
				ON CONFLICT (ip_address) DO UPDATE SET
					sys_name = COALESCE(EXCLUDED.sys_name, devices.sys_name),
					sys_descr = COALESCE(EXCLUDED.sys_descr, devices.sys_descr),
					last_polled_at = NOW(),
					updated_at = NOW()
				RETURNING id
			`, ext.Name, ext.SysName, ext.SysDescr, ipParam, macParam, ext.DeviceType).Scan(&devID)
		} else {
			err = tx.QueryRow(ctx, `
				SELECT id FROM devices
				WHERE is_managed = FALSE AND LOWER(name) = LOWER($1)
				LIMIT 1
			`, ext.Name).Scan(&devID)
			if err != nil {
				err = tx.QueryRow(ctx, `
					INSERT INTO devices (name, sys_name, sys_descr, mac_address, device_type, is_managed, snmp_version, status, last_polled_at)
					VALUES ($1, NULLIF($2, ''), NULLIF($3, ''), $4::macaddr, $5, FALSE, 'none', 'up', NOW())
					RETURNING id
				`, ext.Name, ext.SysName, ext.SysDescr, macParam, ext.DeviceType).Scan(&devID)
			}
		}
		if err != nil {
			return 0, fmt.Errorf("upsert external device %s: %w", ext.Name, err)
		}
		extIDByKey[ext.ExternalKey] = devID
	}

	// 2. Refresh is_uplink flags on scanned devices
	_, err = tx.Exec(ctx, `
		UPDATE device_interfaces
		SET is_uplink = FALSE
		WHERE device_id = ANY($1)
	`, scannedDeviceIDs)
	if err != nil {
		return 0, fmt.Errorf("reset is_uplink flags: %w", err)
	}
	if len(result.UplinkInterfaceIDs) > 0 {
		_, err = tx.Exec(ctx, `
			UPDATE device_interfaces
			SET is_uplink = TRUE
			WHERE id = ANY($1)
		`, result.UplinkInterfaceIDs)
		if err != nil {
			return 0, fmt.Errorf("mark uplink interfaces: %w", err)
		}
	}

	// 3. Upsert MAC + ARP Table Entries
	for _, entry := range result.ResolvedMacArp {
		var ipParam any
		if entry.IPAddress != "" {
			ipParam = entry.IPAddress
		}
		_, err = tx.Exec(ctx, `
			INSERT INTO mac_arp_entries (switch_id, interface_id, vlan_id, mac_address, ip_address, last_seen_at)
			VALUES ($1, $2, $3, $4::macaddr, $5::inet, NOW())
			ON CONFLICT (switch_id, interface_id, mac_address) DO UPDATE SET
				vlan_id = EXCLUDED.vlan_id,
				ip_address = COALESCE(EXCLUDED.ip_address, mac_arp_entries.ip_address),
				last_seen_at = NOW()
		`, entry.SwitchID, entry.InterfaceID, entry.VLANID, entry.MACAddress, ipParam)
		if err != nil {
			return 0, fmt.Errorf("upsert mac_arp_entry %s: %w", entry.MACAddress, err)
		}
	}

	// 4. Upsert Correlated Topology Links
	seenKeys := make([]string, 0, len(result.Links))
	for _, link := range result.Links {
		dstID := link.DstDeviceID
		if dstID == 0 && link.DstExternalKey != "" {
			dstID = extIDByKey[link.DstExternalKey]
		}
		if dstID == 0 || link.SrcDeviceID == 0 {
			continue
		}

		seenKeys = append(seenKeys, link.CanonicalKey)
		_, err = tx.Exec(ctx, `
			INSERT INTO topology_links (
				canonical_key, src_device_id, src_interface_id, dst_device_id, dst_interface_id,
				discovery_protocol, confidence, is_lag, lag_member_total, lag_member_active,
				speed_mbps, status, missed_polls, last_seen_at, updated_at
			) VALUES (
				$1, $2, $3, $4, $5,
				$6, $7, $8, $9, $10,
				$11, $12, 0, NOW(), NOW()
			)
			ON CONFLICT (canonical_key) DO UPDATE SET
				src_device_id = EXCLUDED.src_device_id,
				src_interface_id = COALESCE(EXCLUDED.src_interface_id, topology_links.src_interface_id),
				dst_device_id = EXCLUDED.dst_device_id,
				dst_interface_id = COALESCE(EXCLUDED.dst_interface_id, topology_links.dst_interface_id),
				discovery_protocol = EXCLUDED.discovery_protocol,
				confidence = EXCLUDED.confidence,
				is_lag = EXCLUDED.is_lag,
				lag_member_total = EXCLUDED.lag_member_total,
				lag_member_active = EXCLUDED.lag_member_active,
				speed_mbps = CASE WHEN EXCLUDED.speed_mbps > 0 THEN EXCLUDED.speed_mbps ELSE topology_links.speed_mbps END,
				status = EXCLUDED.status,
				missed_polls = 0,
				last_seen_at = NOW(),
				updated_at = NOW()
		`,
			link.CanonicalKey,
			link.SrcDeviceID,
			link.SrcInterfaceID,
			dstID,
			link.DstInterfaceID,
			link.DiscoveryProtocol,
			link.Confidence,
			link.IsLAG,
			link.LagMemberTotal,
			link.LagMemberActive,
			link.SpeedMbps,
			link.Status,
		)
		if err != nil {
			return 0, fmt.Errorf("upsert topology_link %s: %w", link.CanonicalKey, err)
		}
	}

	// 5. Increment missed_polls for auto-discovered links whose source device was scanned but link disappeared;
	// transition to 'stale' once missed_polls >= 3 (Spec Section 7.3 #4).
	_, err = tx.Exec(ctx, `
		UPDATE topology_links
		SET missed_polls = missed_polls + 1,
		    status = CASE WHEN missed_polls + 1 >= 3 THEN 'stale' ELSE status END,
		    updated_at = NOW()
		WHERE discovery_protocol <> 'manual'
		  AND src_device_id = ANY($1)
		  AND NOT (canonical_key = ANY($2))
	`, scannedDeviceIDs, seenKeys)
	if err != nil {
		return 0, fmt.Errorf("mark stale topology_links: %w", err)
	}

	if err := tx.Commit(ctx); err != nil {
		return 0, fmt.Errorf("commit slow-loop tx: %w", err)
	}

	return len(seenKeys), nil
}

func clampInt64(val uint64) int64 {
	const maxInt64 = uint64(1<<63 - 1)
	if val > maxInt64 {
		return int64(maxInt64)
	}
	return int64(val)
}
