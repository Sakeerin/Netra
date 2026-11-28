<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $isPgsql = DB::getDriverName() === 'pgsql';

        if ($isPgsql) {
            DB::statement('CREATE EXTENSION IF NOT EXISTS timescaledb CASCADE;');

            DB::statement(<<<'SQL'
                CREATE TABLE devices (
                    id                  BIGSERIAL PRIMARY KEY,
                    name                VARCHAR(120) NOT NULL,
                    sys_name            VARCHAR(255),
                    sys_descr           TEXT,
                    sys_object_id       VARCHAR(120),
                    ip_address          INET UNIQUE,
                    mac_address         MACADDR,
                    device_type         VARCHAR(40) NOT NULL DEFAULT 'unknown',
                    vendor              VARCHAR(80),
                    model               VARCHAR(120),
                    is_managed          BOOLEAN NOT NULL DEFAULT TRUE,
                    snmp_version        VARCHAR(10) DEFAULT 'v2c',
                    snmp_port           INT DEFAULT 161,
                    snmp_creds_enc      TEXT,
                    status              VARCHAR(20) NOT NULL DEFAULT 'unknown',
                    latency_ms          REAL,
                    sys_uptime_ticks    BIGINT,
                    last_polled_at      TIMESTAMPTZ,
                    created_at          TIMESTAMPTZ DEFAULT NOW(),
                    updated_at          TIMESTAMPTZ DEFAULT NOW()
                );
            SQL);

            DB::statement(<<<'SQL'
                CREATE TABLE device_interfaces (
                    id                  BIGSERIAL PRIMARY KEY,
                    device_id           BIGINT NOT NULL REFERENCES devices(id) ON DELETE CASCADE,
                    if_index            INT NOT NULL,
                    if_name             VARCHAR(100) NOT NULL,
                    if_alias            VARCHAR(255),
                    if_type             INT,
                    mac_address         MACADDR,
                    speed_mbps          BIGINT DEFAULT 0,
                    admin_status        SMALLINT DEFAULT 1,
                    oper_status         SMALLINT DEFAULT 2,
                    lag_master_if_index INT,
                    is_uplink           BOOLEAN DEFAULT FALSE,
                    last_in_octets      BIGINT,
                    last_out_octets     BIGINT,
                    last_in_errors      BIGINT,
                    last_out_errors     BIGINT,
                    last_in_bps         BIGINT DEFAULT 0,
                    last_out_bps        BIGINT DEFAULT 0,
                    last_util_pct       REAL DEFAULT 0,
                    last_polled_at      TIMESTAMPTZ,
                    UNIQUE (device_id, if_index)
                );
            SQL);
            DB::statement('CREATE INDEX idx_device_interfaces_device ON device_interfaces(device_id);');

            DB::statement(<<<'SQL'
                CREATE TABLE topology_links (
                    id                  BIGSERIAL PRIMARY KEY,
                    canonical_key       VARCHAR(255) NOT NULL UNIQUE,
                    src_device_id       BIGINT NOT NULL REFERENCES devices(id) ON DELETE CASCADE,
                    src_interface_id    BIGINT REFERENCES device_interfaces(id) ON DELETE SET NULL,
                    dst_device_id       BIGINT NOT NULL REFERENCES devices(id) ON DELETE CASCADE,
                    dst_interface_id    BIGINT REFERENCES device_interfaces(id) ON DELETE SET NULL,
                    discovery_protocol  VARCHAR(20) NOT NULL,
                    confidence          VARCHAR(20) NOT NULL,
                    is_lag              BOOLEAN DEFAULT FALSE,
                    lag_member_total    SMALLINT DEFAULT 1,
                    lag_member_active   SMALLINT DEFAULT 1,
                    speed_mbps          BIGINT DEFAULT 0,
                    status              VARCHAR(20) NOT NULL DEFAULT 'up',
                    missed_polls        SMALLINT DEFAULT 0,
                    last_seen_at        TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                    created_at          TIMESTAMPTZ DEFAULT NOW(),
                    updated_at          TIMESTAMPTZ DEFAULT NOW()
                );
            SQL);

            DB::statement(<<<'SQL'
                CREATE TABLE topology_layouts (
                    id                  BIGSERIAL PRIMARY KEY,
                    map_key             VARCHAR(60) NOT NULL DEFAULT 'default',
                    device_id           BIGINT NOT NULL REFERENCES devices(id) ON DELETE CASCADE,
                    pos_x               DOUBLE PRECISION NOT NULL,
                    pos_y               DOUBLE PRECISION NOT NULL,
                    is_locked           BOOLEAN DEFAULT FALSE,
                    updated_by          BIGINT,
                    updated_at          TIMESTAMPTZ DEFAULT NOW(),
                    UNIQUE (map_key, device_id)
                );
            SQL);

            DB::statement(<<<'SQL'
                CREATE TABLE mac_arp_entries (
                    id                  BIGSERIAL PRIMARY KEY,
                    switch_id           BIGINT NOT NULL REFERENCES devices(id) ON DELETE CASCADE,
                    interface_id        BIGINT REFERENCES device_interfaces(id) ON DELETE CASCADE,
                    vlan_id             INT,
                    mac_address         MACADDR NOT NULL,
                    ip_address          INET,
                    vendor_oui          VARCHAR(100),
                    last_seen_at        TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                    UNIQUE (switch_id, interface_id, mac_address)
                );
            SQL);
            DB::statement('CREATE INDEX idx_mac_arp_mac ON mac_arp_entries(mac_address);');
            DB::statement('CREATE INDEX idx_mac_arp_ip ON mac_arp_entries(ip_address);');

            DB::statement(<<<'SQL'
                CREATE TABLE interface_metrics (
                    time                TIMESTAMPTZ NOT NULL,
                    interface_id        BIGINT NOT NULL,
                    device_id           BIGINT NOT NULL,
                    in_bps              BIGINT NOT NULL DEFAULT 0,
                    out_bps             BIGINT NOT NULL DEFAULT 0,
                    util_pct            REAL NOT NULL DEFAULT 0,
                    in_errors_delta     INT NOT NULL DEFAULT 0,
                    out_errors_delta    INT NOT NULL DEFAULT 0,
                    oper_status         SMALLINT NOT NULL,
                    PRIMARY KEY (interface_id, time)
                );
            SQL);
            DB::statement("SELECT create_hypertable('interface_metrics', 'time', if_not_exists => TRUE);");
            DB::statement(<<<'SQL'
                ALTER TABLE interface_metrics SET (
                    timescaledb.compress,
                    timescaledb.compress_segmentby = 'interface_id'
                );
            SQL);
            DB::statement("SELECT add_compression_policy('interface_metrics', INTERVAL '7 days', if_not_exists => TRUE);");
            DB::statement("SELECT add_retention_policy('interface_metrics', INTERVAL '90 days', if_not_exists => TRUE);");

            DB::statement(<<<'SQL'
                CREATE TABLE alerts (
                    id                  BIGSERIAL PRIMARY KEY,
                    fingerprint         VARCHAR(160) NOT NULL,
                    device_id           BIGINT REFERENCES devices(id) ON DELETE CASCADE,
                    link_id             BIGINT REFERENCES topology_links(id) ON DELETE CASCADE,
                    severity            VARCHAR(20) NOT NULL,
                    rule_type           VARCHAR(50) NOT NULL,
                    message             TEXT NOT NULL,
                    metadata            JSONB,
                    status              VARCHAR(20) NOT NULL DEFAULT 'open',
                    triggered_at        TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                    last_notified_at    TIMESTAMPTZ,
                    acknowledged_at     TIMESTAMPTZ,
                    acknowledged_by     BIGINT,
                    resolved_at         TIMESTAMPTZ
                );
            SQL);
            DB::statement('CREATE INDEX idx_alerts_status_triggered ON alerts(status, triggered_at DESC);');
            DB::statement('CREATE INDEX idx_alerts_fingerprint_status ON alerts(fingerprint, status);');

            DB::statement(<<<'SQL'
                CREATE TABLE notification_channels (
                    id                        BIGSERIAL PRIMARY KEY,
                    name                      VARCHAR(120) NOT NULL,
                    driver                    VARCHAR(30) NOT NULL,
                    config_enc                TEXT NOT NULL,
                    severities                JSONB NOT NULL DEFAULT '["critical","warning"]',
                    notify_on_resolved        BOOLEAN NOT NULL DEFAULT TRUE,
                    cooldown_minutes          INT NOT NULL DEFAULT 15,
                    quiet_hours_start         TIME,
                    quiet_hours_end           TIME,
                    bypass_quiet_for_critical BOOLEAN NOT NULL DEFAULT TRUE,
                    is_active                 BOOLEAN NOT NULL DEFAULT TRUE,
                    created_at                TIMESTAMPTZ DEFAULT NOW(),
                    updated_at                TIMESTAMPTZ DEFAULT NOW()
                );
            SQL);

            DB::statement(<<<'SQL'
                CREATE TABLE alert_delivery_logs (
                    id                  BIGSERIAL PRIMARY KEY,
                    alert_id            BIGINT REFERENCES alerts(id) ON DELETE SET NULL,
                    channel_id          BIGINT NOT NULL REFERENCES notification_channels(id) ON DELETE CASCADE,
                    event_type          VARCHAR(20) NOT NULL,
                    target_id           VARCHAR(120),
                    retry_key           UUID NOT NULL,
                    status              VARCHAR(20) NOT NULL,
                    http_status         INT,
                    provider_request_id VARCHAR(120),
                    error_message       TEXT,
                    sent_at             TIMESTAMPTZ NOT NULL DEFAULT NOW()
                );
            SQL);
            DB::statement('CREATE INDEX idx_delivery_logs_channel_sent ON alert_delivery_logs(channel_id, sent_at DESC);');

            return;
        }

        // Portable Schema Builder fallback for SQLite automated testing
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('sys_name', 255)->nullable();
            $table->text('sys_descr')->nullable();
            $table->string('sys_object_id', 120)->nullable();
            $table->string('ip_address', 45)->nullable()->unique();
            $table->string('mac_address', 32)->nullable();
            $table->string('device_type', 40)->default('unknown');
            $table->string('vendor', 80)->nullable();
            $table->string('model', 120)->nullable();
            $table->boolean('is_managed')->default(true);
            $table->string('snmp_version', 10)->nullable()->default('v2c');
            $table->integer('snmp_port')->default(161);
            $table->text('snmp_creds_enc')->nullable();
            $table->string('status', 20)->default('unknown');
            $table->float('latency_ms')->nullable();
            $table->bigInteger('sys_uptime_ticks')->nullable();
            $table->timestampTz('last_polled_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('device_interfaces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained('devices')->cascadeOnDelete();
            $table->integer('if_index');
            $table->string('if_name', 100);
            $table->string('if_alias', 255)->nullable();
            $table->integer('if_type')->nullable();
            $table->string('mac_address', 32)->nullable();
            $table->bigInteger('speed_mbps')->default(0);
            $table->smallInteger('admin_status')->default(1);
            $table->smallInteger('oper_status')->default(2);
            $table->integer('lag_master_if_index')->nullable();
            $table->boolean('is_uplink')->default(false);
            $table->bigInteger('last_in_octets')->nullable();
            $table->bigInteger('last_out_octets')->nullable();
            $table->bigInteger('last_in_errors')->nullable();
            $table->bigInteger('last_out_errors')->nullable();
            $table->bigInteger('last_in_bps')->default(0);
            $table->bigInteger('last_out_bps')->default(0);
            $table->float('last_util_pct')->default(0);
            $table->timestampTz('last_polled_at')->nullable();
            $table->unique(['device_id', 'if_index']);
            $table->index('device_id', 'idx_device_interfaces_device');
        });

        Schema::create('topology_links', function (Blueprint $table) {
            $table->id();
            $table->string('canonical_key', 255)->unique();
            $table->foreignId('src_device_id')->constrained('devices')->cascadeOnDelete();
            $table->foreignId('src_interface_id')->nullable()->constrained('device_interfaces')->nullOnDelete();
            $table->foreignId('dst_device_id')->constrained('devices')->cascadeOnDelete();
            $table->foreignId('dst_interface_id')->nullable()->constrained('device_interfaces')->nullOnDelete();
            $table->string('discovery_protocol', 20);
            $table->string('confidence', 20);
            $table->boolean('is_lag')->default(false);
            $table->smallInteger('lag_member_total')->default(1);
            $table->smallInteger('lag_member_active')->default(1);
            $table->bigInteger('speed_mbps')->default(0);
            $table->string('status', 20)->default('up');
            $table->smallInteger('missed_polls')->default(0);
            $table->timestampTz('last_seen_at')->useCurrent();
            $table->timestampsTz();
        });

        Schema::create('topology_layouts', function (Blueprint $table) {
            $table->id();
            $table->string('map_key', 60)->default('default');
            $table->foreignId('device_id')->constrained('devices')->cascadeOnDelete();
            $table->double('pos_x');
            $table->double('pos_y');
            $table->boolean('is_locked')->default(false);
            $table->bigInteger('updated_by')->nullable();
            $table->timestampTz('updated_at')->useCurrent();
            $table->unique(['map_key', 'device_id']);
        });

        Schema::create('mac_arp_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('switch_id')->constrained('devices')->cascadeOnDelete();
            $table->foreignId('interface_id')->nullable()->constrained('device_interfaces')->cascadeOnDelete();
            $table->integer('vlan_id')->nullable();
            $table->string('mac_address', 32);
            $table->string('ip_address', 45)->nullable();
            $table->string('vendor_oui', 100)->nullable();
            $table->timestampTz('last_seen_at')->useCurrent();
            $table->unique(['switch_id', 'interface_id', 'mac_address']);
            $table->index('mac_address', 'idx_mac_arp_mac');
            $table->index('ip_address', 'idx_mac_arp_ip');
        });

        Schema::create('interface_metrics', function (Blueprint $table) {
            $table->timestampTz('time');
            $table->unsignedBigInteger('interface_id');
            $table->unsignedBigInteger('device_id');
            $table->bigInteger('in_bps')->default(0);
            $table->bigInteger('out_bps')->default(0);
            $table->float('util_pct')->default(0);
            $table->integer('in_errors_delta')->default(0);
            $table->integer('out_errors_delta')->default(0);
            $table->smallInteger('oper_status');
            $table->primary(['interface_id', 'time']);
        });

        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            $table->string('fingerprint', 160);
            $table->foreignId('device_id')->nullable()->constrained('devices')->cascadeOnDelete();
            $table->foreignId('link_id')->nullable()->constrained('topology_links')->cascadeOnDelete();
            $table->string('severity', 20);
            $table->string('rule_type', 50);
            $table->text('message');
            $table->json('metadata')->nullable();
            $table->string('status', 20)->default('open');
            $table->timestampTz('triggered_at')->useCurrent();
            $table->timestampTz('last_notified_at')->nullable();
            $table->timestampTz('acknowledged_at')->nullable();
            $table->unsignedBigInteger('acknowledged_by')->nullable();
            $table->timestampTz('resolved_at')->nullable();
            $table->index(['status', 'triggered_at'], 'idx_alerts_status_triggered');
            $table->index(['fingerprint', 'status'], 'idx_alerts_fingerprint_status');
        });

        Schema::create('notification_channels', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('driver', 30);
            $table->text('config_enc');
            $table->json('severities');
            $table->boolean('notify_on_resolved')->default(true);
            $table->integer('cooldown_minutes')->default(15);
            $table->time('quiet_hours_start')->nullable();
            $table->time('quiet_hours_end')->nullable();
            $table->boolean('bypass_quiet_for_critical')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        Schema::create('alert_delivery_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alert_id')->nullable()->constrained('alerts')->nullOnDelete();
            $table->foreignId('channel_id')->constrained('notification_channels')->cascadeOnDelete();
            $table->string('event_type', 20);
            $table->string('target_id', 120)->nullable();
            $table->uuid('retry_key');
            $table->string('status', 20);
            $table->integer('http_status')->nullable();
            $table->string('provider_request_id', 120)->nullable();
            $table->text('error_message')->nullable();
            $table->timestampTz('sent_at')->useCurrent();
            $table->index(['channel_id', 'sent_at'], 'idx_delivery_logs_channel_sent');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_delivery_logs');
        Schema::dropIfExists('notification_channels');
        Schema::dropIfExists('alerts');
        Schema::dropIfExists('interface_metrics');
        Schema::dropIfExists('mac_arp_entries');
        Schema::dropIfExists('topology_layouts');
        Schema::dropIfExists('topology_links');
        Schema::dropIfExists('device_interfaces');
        Schema::dropIfExists('devices');
    }
};
