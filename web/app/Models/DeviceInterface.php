<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceInterface extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'device_id',
        'if_index',
        'if_name',
        'if_alias',
        'if_type',
        'mac_address',
        'speed_mbps',
        'admin_status',
        'oper_status',
        'lag_master_if_index',
        'is_uplink',
        'last_in_octets',
        'last_out_octets',
        'last_in_errors',
        'last_out_errors',
        'last_in_bps',
        'last_out_bps',
        'last_util_pct',
        'last_polled_at',
    ];

    protected function casts(): array
    {
        return [
            'if_index' => 'integer',
            'if_type' => 'integer',
            'speed_mbps' => 'integer',
            'admin_status' => 'integer',
            'oper_status' => 'integer',
            'lag_master_if_index' => 'integer',
            'is_uplink' => 'boolean',
            'last_in_octets' => 'integer',
            'last_out_octets' => 'integer',
            'last_in_errors' => 'integer',
            'last_out_errors' => 'integer',
            'last_in_bps' => 'integer',
            'last_out_bps' => 'integer',
            'last_util_pct' => 'float',
            'last_polled_at' => 'datetime',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'device_id');
    }
}
