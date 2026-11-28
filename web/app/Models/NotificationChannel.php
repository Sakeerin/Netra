<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;
use Throwable;

class NotificationChannel extends Model
{
    protected $fillable = [
        'name',
        'driver',
        'config_enc',
        'severities',
        'notify_on_resolved',
        'cooldown_minutes',
        'quiet_hours_start',
        'quiet_hours_end',
        'bypass_quiet_for_critical',
        'is_active',
    ];

    protected $hidden = [
        'config_enc',
    ];

    protected function casts(): array
    {
        return [
            'severities' => 'array',
            'notify_on_resolved' => 'boolean',
            'cooldown_minutes' => 'integer',
            'bypass_quiet_for_critical' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function setConfig(array $config): void
    {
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

    public function deliveryLogs(): HasMany
    {
        return $this->hasMany(AlertDeliveryLog::class, 'channel_id');
    }
}
