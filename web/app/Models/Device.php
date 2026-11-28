<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;
use Throwable;

class Device extends Model
{
    use HasFactory;

    public const TYPES = [
        'switch',
        'firewall',
        'router',
        'ap',
        'server',
        'nas',
        'hypervisor',
        'idrac',
        'ip_phone',
        'unknown',
    ];

    public const SNMP_VERSIONS = ['v2c', 'v3', 'none'];

    protected $fillable = [
        'name',
        'sys_name',
        'sys_descr',
        'sys_object_id',
        'ip_address',
        'mac_address',
        'device_type',
        'vendor',
        'model',
        'is_managed',
        'snmp_version',
        'snmp_port',
        'snmp_creds_enc',
        'status',
        'latency_ms',
        'sys_uptime_ticks',
        'last_polled_at',
    ];

    protected $hidden = [
        'snmp_creds_enc',
    ];

    protected function casts(): array
    {
        return [
            'is_managed' => 'boolean',
            'snmp_port' => 'integer',
            'latency_ms' => 'float',
            'sys_uptime_ticks' => 'integer',
            'last_polled_at' => 'datetime',
        ];
    }

    public function setSnmpCredentials(?array $credentials): void
    {
        if (empty($credentials)) {
            $this->attributes['snmp_creds_enc'] = null;
            return;
        }

        $normalized = [
            'community' => $credentials['community'] ?? null,
            'username' => $credentials['username'] ?? null,
            'security_level' => $credentials['security_level'] ?? null,
            'auth_protocol' => $credentials['auth_protocol'] ?? null,
            'auth_passphrase' => $credentials['auth_passphrase'] ?? null,
            'priv_protocol' => $credentials['priv_protocol'] ?? null,
            'priv_passphrase' => $credentials['priv_passphrase'] ?? null,
        ];

        $this->attributes['snmp_creds_enc'] = Crypt::encryptString(
            json_encode($normalized, JSON_THROW_ON_ERROR)
        );
    }

    public function getDecryptedSnmpCredentials(): array
    {
        $default = [
            'community' => null,
            'username' => null,
            'security_level' => null,
            'auth_protocol' => null,
            'auth_passphrase' => null,
            'priv_protocol' => null,
            'priv_passphrase' => null,
        ];

        if (empty($this->snmp_creds_enc)) {
            return $default;
        }

        try {
            $decoded = json_decode(Crypt::decryptString($this->snmp_creds_enc), true, 512, JSON_THROW_ON_ERROR);
            return array_merge($default, is_array($decoded) ? $decoded : []);
        } catch (Throwable) {
            return $default;
        }
    }

    public function hasSnmpCredentials(): bool
    {
        return ! empty($this->snmp_creds_enc);
    }

    public function interfaces(): HasMany
    {
        return $this->hasMany(DeviceInterface::class, 'device_id');
    }

    public function outgoingLinks(): HasMany
    {
        return $this->hasMany(TopologyLink::class, 'src_device_id');
    }

    public function incomingLinks(): HasMany
    {
        return $this->hasMany(TopologyLink::class, 'dst_device_id');
    }

    public function layouts(): HasMany
    {
        return $this->hasMany(TopologyLayout::class, 'device_id');
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(Alert::class, 'device_id');
    }
}
