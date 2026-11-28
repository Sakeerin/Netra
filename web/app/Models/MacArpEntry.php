<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MacArpEntry extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'switch_id',
        'interface_id',
        'vlan_id',
        'mac_address',
        'ip_address',
        'vendor_oui',
        'last_seen_at',
    ];

    protected function casts(): array
    {
        return [
            'vlan_id' => 'integer',
            'last_seen_at' => 'datetime',
        ];
    }

    public function switchDevice(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'switch_id');
    }

    public function interface(): BelongsTo
    {
        return $this->belongsTo(DeviceInterface::class, 'interface_id');
    }
}
