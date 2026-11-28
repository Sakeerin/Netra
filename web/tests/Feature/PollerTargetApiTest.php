<?php

namespace Tests\Feature;

use App\Models\Device;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PollerTargetApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_poller_targets_endpoint_rejects_missing_or_invalid_token(): void
    {
        $this->getJson('/api/internal/poller/targets')
            ->assertStatus(401);

        $this->withHeader('X-Netra-Poller-Token', 'wrong-secret')
            ->getJson('/api/internal/poller/targets')
            ->assertStatus(401);
    }

    public function test_poller_targets_endpoint_returns_decrypted_snmp_credentials_for_managed_devices(): void
    {
        $managedSwitch = new Device([
            'name' => 'Cisco C1300-24XS',
            'ip_address' => '10.0.1.200',
            'device_type' => 'switch',
            'is_managed' => true,
            'snmp_version' => 'v2c',
            'snmp_port' => 161,
            'status' => 'up',
        ]);
        $managedSwitch->setSnmpCredentials(['community' => 'public_ro']);
        $managedSwitch->save();

        // Unmanaged external LLDP neighbor should NOT be returned as an active poll target
        Device::create([
            'name' => 'External-ISP-Switch',
            'ip_address' => null,
            'device_type' => 'switch',
            'is_managed' => false,
            'snmp_version' => 'none',
            'status' => 'up',
        ]);

        $token = (string) config('netra.poller_token');

        $response = $this->withHeader('X-Netra-Poller-Token', $token)
            ->getJson('/api/internal/poller/targets');

        $response->assertOk()
            ->assertJsonStructure([
                'poll_interval_sec',
                'topology_interval_sec',
                'targets' => [
                    [
                        'id',
                        'name',
                        'ip_address',
                        'device_type',
                        'snmp_version',
                        'snmp_port',
                        'snmp_credentials' => [
                            'community',
                            'username',
                            'auth_protocol',
                            'auth_passphrase',
                            'priv_protocol',
                            'priv_passphrase',
                        ],
                    ],
                ],
            ])
            ->assertJsonCount(1, 'targets')
            ->assertJsonPath('targets.0.name', 'Cisco C1300-24XS')
            ->assertJsonPath('targets.0.ip_address', '10.0.1.200')
            ->assertJsonPath('targets.0.snmp_credentials.community', 'public_ro');
    }
}
