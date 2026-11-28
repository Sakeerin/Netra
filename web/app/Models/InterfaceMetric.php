<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InterfaceMetric extends Model
{
    public $timestamps = false;
    public $incrementing = false;

    protected $table = 'interface_metrics';

    protected $fillable = [
        'time',
        'interface_id',
        'device_id',
        'in_bps',
        'out_bps',
        'util_pct',
        'in_errors_delta',
        'out_errors_delta',
        'oper_status',
    ];

    protected function casts(): array
    {
        return [
            'time' => 'datetime',
            'interface_id' => 'integer',
            'device_id' => 'integer',
            'in_bps' => 'integer',
            'out_bps' => 'integer',
            'util_pct' => 'float',
            'in_errors_delta' => 'integer',
            'out_errors_delta' => 'integer',
            'oper_status' => 'integer',
        ];
    }
}
