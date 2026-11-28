<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlertDeliveryLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'alert_id',
        'channel_id',
        'event_type',
        'target_id',
        'retry_key',
        'status',
        'http_status',
        'provider_request_id',
        'error_message',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'http_status' => 'integer',
            'sent_at' => 'datetime',
        ];
    }

    public function alert(): BelongsTo
    {
        return $this->belongsTo(Alert::class, 'alert_id');
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(NotificationChannel::class, 'channel_id');
    }
}
