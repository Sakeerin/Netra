<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TopologyLayout extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'map_key',
        'device_id',
        'pos_x',
        'pos_y',
        'is_locked',
        'updated_by',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'pos_x' => 'float',
            'pos_y' => 'float',
            'is_locked' => 'boolean',
            'updated_at' => 'datetime',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'device_id');
    }
}
