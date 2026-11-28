<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Alert extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'fingerprint',
        'device_id',
        'link_id',
        'severity',
        'rule_type',
        'message',
        'metadata',
        'status',
        'triggered_at',
        'last_notified_at',
        'acknowledged_at',
        'acknowledged_by',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'triggered_at' => 'datetime',
            'last_notified_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'device_id');
    }

    public function link(): BelongsTo
    {
        return $this->belongsTo(TopologyLink::class, 'link_id');
    }
}
