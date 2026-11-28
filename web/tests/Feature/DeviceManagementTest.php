<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeviceManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/devices')->assertRedirect('/login');
    }

    public function test_admin_can_create_update_and_delete_device_with_encrypted_snmp_credentials(): void
    {
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@netra.local',
            'role' => 'admin',
            'password' => 'password',
        ]);

        $this->actingAs($admin)
            ->post('/devices', [
                'name' => 'DELL X1026P',
                'ip_address' => '10.0.1.100',
                'mac_address' => '00:1a:2b:10:01:64',
                'device_type' => 'switch',
                'vendor' => 'Dell',
                'model' => 'X1026P',
                'is_managed' => true,
                'snmp_version' => 'v2c',
                'snmp_port' => 161,
                'snmp_community' => 'super_secret_ro',
            ])
            ->assertRedirect('/devices');

        $device = Device::where('ip_address', '10.0.1.100')->firstOrFail();

        // Ensure raw DB value is encrypted and never plaintext
        $rawEnc = DB::table('devices')->where('id', $device->id)->value('snmp_creds_enc');
        $this->assertNotEmpty($rawEnc);
        $this->assertStringNotContainsString('super_secret_ro', (string) $rawEnc);
        $this->assertSame('super_secret_ro', $device->getDecryptedSnmpCredentials()['community']);

        // Update without supplying new community preserves encrypted community
        $this->actingAs($admin)
            ->put("/devices/{$device->id}", [
                'name' => 'DELL X1026P - Floor 1',
                'ip_address' => '10.0.1.100',
                'mac_address' => '00:1a:2b:10:01:64',
                'device_type' => 'switch',
                'vendor' => 'Dell',
                'model' => 'X1026P',
                'is_managed' => true,
                'snmp_version' => 'v2c',
                'snmp_port' => 161,
                'snmp_community' => '',
            ])
            ->assertRedirect('/devices');

        $device->refresh();
        $this->assertSame('DELL X1026P - Floor 1', $device->name);
        $this->assertSame('super_secret_ro', $device->getDecryptedSnmpCredentials()['community']);

        // Delete device
        $this->actingAs($admin)
            ->delete("/devices/{$device->id}")
            ->assertRedirect('/devices');

        $this->assertDatabaseMissing('devices', ['id' => $device->id]);
    }
}
