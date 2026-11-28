<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Device */
class PollerTargetResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $creds = $this->getDecryptedSnmpCredentials();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'ip_address' => $this->ip_address,
            'device_type' => $this->device_type,
            'snmp_version' => $this->snmp_version ?? 'none',
            'snmp_port' => $this->snmp_port ?? 161,
            'snmp_credentials' => [
                'community' => $creds['community'] ?? null,
                'username' => $creds['username'] ?? null,
                'security_level' => $creds['security_level'] ?? null,
                'auth_protocol' => $creds['auth_protocol'] ?? null,
                'auth_passphrase' => $creds['auth_passphrase'] ?? null,
                'priv_protocol' => $creds['priv_protocol'] ?? null,
                'priv_passphrase' => $creds['priv_passphrase'] ?? null,
            ],
        ];
    }
}
