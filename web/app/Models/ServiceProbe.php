<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;
use Throwable;

class ServiceProbe extends Model
{
    public const TYPES = [
        'ssl_cert',
        'http',
        'tcp_service',
        'dns',
        'proxmox_api',
        'hardware_sensor',
    ];

    public const CATEGORIES = [
        'ssl',
        'microsoft',
        'database',
        'virtualization',
        'hardware',
        'web',
    ];

    protected $fillable = [
        'device_id',
        'name',
        'probe_type',
        'service_category',
        'target',
        'port',
        'config_enc',
        'warn_days_before_expiry',
        'critical_days_before_expiry',
        'status',
        'latency_ms',
        'ssl_expires_at',
        'ssl_days_remaining',
        'ssl_issuer',
        'metrics',
        'last_message',
        'is_active',
        'last_checked_at',
    ];

    protected $hidden = [
        'config_enc',
    ];

    protected function casts(): array
    {
        return [
            'port' => 'integer',
            'warn_days_before_expiry' => 'integer',
            'critical_days_before_expiry' => 'integer',
            'latency_ms' => 'float',
            'ssl_expires_at' => 'datetime',
            'ssl_days_remaining' => 'integer',
            'metrics' => 'array',
            'is_active' => 'boolean',
            'last_checked_at' => 'datetime',
        ];
    }

    public function setConfig(?array $config): void
    {
        if (empty($config)) {
            $this->attributes['config_enc'] = null;
            return;
        }

        $this->attributes['config_enc'] = Crypt::encryptString(
            json_encode($config, JSON_THROW_ON_ERROR)
        );
    }

    public function getDecryptedConfig(): array
    {
        if (empty($this->config_enc)) {
            return [];
        }

        try {
            $decoded = json_decode(Crypt::decryptString($this->config_enc), true, 512, JSON_THROW_ON_ERROR);
            return is_array($decoded) ? $decoded : [];
        } catch (Throwable) {
            return [];
        }
    }

    public function hasSecretConfig(): bool
    {
        return ! empty($this->config_enc);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'device_id');
    }
}
