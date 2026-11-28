<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\Device;
use App\Models\TopologyLink;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeederAndProbeTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_populates_admin_18_devices_links_and_alerts(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('email', 'admin@netra.local')->first();
        $this->assertNotNull($admin);
        $this->assertSame('admin', $admin->role);

        $this->assertSame(18, Device::count());
        $this->assertGreaterThanOrEqual(5, TopologyLink::count());
        $this->assertSame(1, Alert::where('status', 'open')->count());

        // Verify v3 device credentials decrypt cleanly via Poller API
        $token = (string) config('netra.poller_token');
        $res = $this->withHeader('X-Netra-Poller-Token', $token)
            ->getJson('/api/internal/poller/targets')
            ->assertOk();

        $targets = collect($res->json('targets'));
        $this->assertCount(17, $targets); // 17 managed devices, 1 unmanaged LLDP neighbor excluded

        $fg = $targets->firstWhere('name', 'FortiGate-100F-Edge');
        $this->assertNotNull($fg);
        $this->assertSame('v3', $fg['snmp_version']);
        $this->assertSame('netra_snmpv3', $fg['snmp_credentials']['username']);
        $this->assertSame('SHA', $fg['snmp_credentials']['auth_protocol']);
        $this->assertSame('AES', $fg['snmp_credentials']['priv_protocol']);

        // Verify authenticated Admin can access Dashboard and Devices Index
        $this->actingAs($admin)->get('/dashboard')->assertOk();
        $this->actingAs($admin)->get('/devices')->assertOk();
    }

    public function test_snmp_probe_endpoint_validates_and_handles_unreachable_target_gracefully(): void
    {
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@netra.local',
            'role' => 'admin',
            'password' => 'password',
        ]);

        $this->actingAs($admin)
            ->postJson('/devices/test-snmp', [
                'ip_address' => '127.0.0.1',
                'snmp_version' => 'none',
                'snmp_port' => 161,
            ])
            ->assertOk()
            ->assertJsonStructure([
                'reachable',
                'protocol',
                'latency_ms',
                'message',
            ]);
    }
}
