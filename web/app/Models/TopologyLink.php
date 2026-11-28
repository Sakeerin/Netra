<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TopologyLink extends Model
{
    protected $fillable = [
        'canonical_key',
        'src_device_id',
        'src_interface_id',
        'dst_device_id',
        'dst_interface_id',
        'discovery_protocol',
        'confidence',
        'is_lag',
        'lag_member_total',
        'lag_member_active',
        'speed_mbps',
        'status',
        'missed_polls',
        'last_seen_at',
    ];

    protected function casts(): array
    {
        return [
            'is_lag' => 'boolean',
            'lag_member_total' => 'integer',
            'lag_member_active' => 'integer',
            'speed_mbps' => 'integer',
            'missed_polls' => 'integer',
            'last_seen_at' => 'datetime',
        ];
    }

    public function sourceDevice(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'src_device_id');
    }

    public function sourceInterface(): BelongsTo
    {
        return $this->belongsTo(DeviceInterface::class, 'src_interface_id');
    }

    public function targetDevice(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'dst_device_id');
    }

    public function targetInterface(): BelongsTo
    {
        return $this->belongsTo(DeviceInterface::class, 'dst_interface_id');
    }
}
