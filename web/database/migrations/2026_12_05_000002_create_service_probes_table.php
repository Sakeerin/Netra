<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement(<<<'SQL'
                CREATE TABLE service_probes (
                    id                          BIGSERIAL PRIMARY KEY,
                    device_id                   BIGINT REFERENCES devices(id) ON DELETE SET NULL,
                    name                        VARCHAR(140) NOT NULL,
                    probe_type                  VARCHAR(40) NOT NULL,
                        -- ssl_cert, http, tcp_service, dns, proxmox_api, hardware_sensor
                    service_category            VARCHAR(40) NOT NULL DEFAULT 'web',
                        -- ssl, microsoft, database, virtualization, hardware, web
                    target                      VARCHAR(255) NOT NULL,
                    port                        INT,
                    config_enc                  TEXT,
                    warn_days_before_expiry     INT NOT NULL DEFAULT 30,
                    critical_days_before_expiry INT NOT NULL DEFAULT 7,
                    status                      VARCHAR(20) NOT NULL DEFAULT 'unknown',
                    latency_ms                  REAL,
                    ssl_expires_at              TIMESTAMPTZ,
                    ssl_days_remaining          INT,
                    ssl_issuer                  VARCHAR(180),
                    metrics                     JSONB,
                    last_message                TEXT,
                    is_active                   BOOLEAN NOT NULL DEFAULT TRUE,
                    last_checked_at             TIMESTAMPTZ,
                    created_at                  TIMESTAMPTZ DEFAULT NOW(),
                    updated_at                  TIMESTAMPTZ DEFAULT NOW()
                );
            SQL);
            DB::statement('CREATE INDEX idx_service_probes_status_type ON service_probes(status, probe_type);');

            return;
        }

        Schema::create('service_probes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->nullable()->constrained('devices')->nullOnDelete();
            $table->string('name', 140);
            $table->string('probe_type', 40);
            $table->string('service_category', 40)->default('web');
            $table->string('target', 255);
            $table->integer('port')->nullable();
            $table->text('config_enc')->nullable();
            $table->integer('warn_days_before_expiry')->default(30);
            $table->integer('critical_days_before_expiry')->default(7);
            $table->string('status', 20)->default('unknown');
            $table->float('latency_ms')->nullable();
            $table->timestampTz('ssl_expires_at')->nullable();
            $table->integer('ssl_days_remaining')->nullable();
            $table->string('ssl_issuer', 180)->nullable();
            $table->json('metrics')->nullable();
            $table->text('last_message')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampTz('last_checked_at')->nullable();
            $table->timestampsTz();
            $table->index(['status', 'probe_type'], 'idx_service_probes_status_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_probes');
    }
};
