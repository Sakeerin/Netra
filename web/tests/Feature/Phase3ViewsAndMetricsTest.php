<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\Device;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase3ViewsAndMetricsTest extends TestCase
{
    use RefreshDatabase;

    public function test_historical_metrics_port_mac_lookup_and_alerts_workflow(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@netra.local')->firstOrFail();
        $core = Device::where('name', 'Cisco C1300-24XS')->firstOrFail();

        // 1) Historical TimescaleDB Metrics API
        $metrics = $this->actingAs($admin)
            ->getJson("/api/topology/metrics?device_id={$core->id}&range=1h")
            ->assertOk();

        $this->assertNotEmpty($metrics->json('points'));
        $this->assertGreaterThan(0, $metrics->json('summary.peak_in_bps'));

        // 2) Port / MAC / ARP Lookup Page (including Cisco-style hex query bc24.11)
        $this->actingAs($admin)
            ->get('/network/port-mac?search=bc24.11')
            ->assertOk();

        // 3) Alerts Acknowledge & Resolve Workflow
        $openAlert = Alert::where('status', 'open')->firstOrFail();

        $this->actingAs($admin)
            ->get('/alerts')
            ->assertOk();

        $this->actingAs($admin)
            ->post("/alerts/{$openAlert->id}/acknowledge")
            ->assertRedirect();

        $this->assertSame('acknowledged', $openAlert->fresh()?->status);

        $this->actingAs($admin)
            ->post("/alerts/{$openAlert->id}/resolve")
            ->assertRedirect();

        $this->assertSame('resolved', $openAlert->fresh()?->status);

        // 4) Notification Settings Page
        $this->actingAs($admin)
            ->get('/settings/notifications')
            ->assertOk();
    }
}
