<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Device */
class DeviceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $creds = $this->getDecryptedSnmpCredentials();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'sys_name' => $this->sys_name,
            'sys_descr' => $this->sys_descr,
            'sys_object_id' => $this->sys_object_id,
            'ip_address' => $this->ip_address,
            'mac_address' => $this->mac_address,
            'device_type' => $this->device_type,
            'vendor' => $this->vendor,
            'model' => $this->model,
            'is_managed' => $this->is_managed,
            'snmp_version' => $this->snmp_version,
            'snmp_port' => $this->snmp_port,
            'has_snmp_credentials' => $this->hasSnmpCredentials(),
            'snmp_username_hint' => $creds['username'] ?? null,
            'snmp_security_level' => $creds['security_level'] ?? 'authPriv',
            'snmp_auth_protocol' => $creds['auth_protocol'] ?? 'SHA',
            'snmp_priv_protocol' => $creds['priv_protocol'] ?? 'AES',
            'status' => $this->status,
            'latency_ms' => $this->latency_ms,
            'sys_uptime_ticks' => $this->sys_uptime_ticks,
            'interfaces_count' => $this->whenCounted('interfaces'),
            'last_polled_at' => $this->last_polled_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
