<?php

namespace Tests\Feature;

use App\Models\AlertDeliveryLog;
use App\Models\NotificationChannel;
use App\Models\ServiceProbe;
use App\Models\User;
use App\Services\CapacityForecastService;
use App\Services\Notifications\LineMessagingService;
use App\Services\ProbeRunnerService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Phase4EnterpriseFeaturesTest extends TestCase
{
    use RefreshDatabase;

    public function test_capacity_forecasting_detects_upward_growth_and_projects_days_to_threshold(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@netra.local')->firstOrFail();

        $analysis = app(CapacityForecastService::class)->analyze(30);
        $this->assertGreaterThan(0, $analysis['summary']['analyzed_ports']);

        $gi22 = collect($analysis['items'])->firstWhere('if_name', 'Gi1/0/22');
        $this->assertNotNull($gi22);
        $this->assertGreaterThan(0, $gi22['growth_pct_per_week']);
        $this->assertNotNull($gi22['days_to_threshold']);
        $this->assertContains($gi22['risk_level'], ['warning', 'critical']);

        $this->actingAs($admin)
            ->get('/capacity?days=30')
            ->assertOk();
    }

    public function test_weekly_health_report_renders_exports_pdf_view_and_pushes_line_flex(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@netra.local')->firstOrFail();

        // Activate seeded LINE channel with token & target
        $channel = NotificationChannel::where('driver', 'line_messaging')->firstOrFail();
        $channel->is_active = true;
        $channel->setConfig([
            'channel_access_token' => 'weekly_report_line_token',
            'channel_secret' => 'weekly_secret',
            'target_ids' => ['Cweeklygroup0123456789abcdef01234'],
        ]);
        $channel->save();

        Http::fake([
            LineMessagingService::PUSH_ENDPOINT => Http::response(
                ['sentMessages' => [['id' => 'wk-1']]],
                200,
                ['X-Line-Request-Id' => 'req-weekly-01']
            ),
        ]);

        // 1) Interactive Weekly Report Page
        $this->actingAs($admin)
            ->get('/reports/weekly')
            ->assertOk();

        // 2) Printable A4 PDF Export View
        $this->actingAs($admin)
            ->get('/reports/weekly/export?print=0')
            ->assertOk()
            ->assertSee('NETRA NOC')
            ->assertSee('Network Availability');

        // 3) Manual / Scheduled LINE Weekly Flex Push
        $this->artisan('netra:send-weekly-report')->assertExitCode(0);

        Http::assertSentCount(1);
        $this->assertSame(
            1,
            AlertDeliveryLog::where('event_type', 'weekly_report')->where('status', 'sent')->count()
        );
    }

    public function test_proxmox_and_http_service_probes_encrypt_secrets_parse_metrics_and_open_alerts(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@netra.local')->firstOrFail();

        // Create a Proxmox Probe via Controller and verify encrypted token storage
        $this->actingAs($admin)
            ->post('/probes', [
                'name' => 'Proxmox VE Node 02',
                'probe_type' => 'proxmox_api',
                'service_category' => 'virtualization',
                'target' => '10.0.1.22',
                'port' => 8006,
                'api_token_id' => 'root@pam!netra',
                'api_token_secret' => 'super_secret_pve_token_999',
                'is_active' => true,
            ])
            ->assertRedirect('/probes');

        $probe = ServiceProbe::where('name', 'Proxmox VE Node 02')->firstOrFail();
        $rawEnc = DB::table('service_probes')->where('id', $probe->id)->value('config_enc');
        $this->assertStringNotContainsString('super_secret_pve_token_999', (string) $rawEnc);
        $this->assertSame('super_secret_pve_token_999', $probe->getDecryptedConfig()['api_token_secret']);

        // Fake Proxmox VE API returning high CPU (94%) -> Warning status & Alert triggered
        Http::fake([
            'https://10.0.1.22:8006/api2/json/nodes' => Http::response([
                'data' => [
                    [
                        'node' => 'pve2',
                        'status' => 'online',
                        'cpu' => 0.94,
                        'mem' => 12_000_000_000,
                        'maxmem' => 16_000_000_000,
                    ],
                ],
            ], 200),
        ]);

        $updated = app(ProbeRunnerService::class)->runProbe($probe, dispatchImmediately: true);
        $this->assertSame('warning', $updated->status);
        $this->assertEquals(94.0, $updated->metrics['cpu_pct']);
        $this->assertDatabaseHas('alerts', [
            'fingerprint' => "probe:{$probe->id}",
            'status' => 'open',
            'severity' => 'warning',
        ]);

        // Verify Probes UI renders cleanly
        $this->actingAs($admin)
            ->get('/probes?category=ssl')
            ->assertOk();
    }
}
