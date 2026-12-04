<?php

namespace Tests\Feature;

use App\Http\Controllers\Webhooks\LineWebhookController;
use App\Jobs\DispatchAlertNotificationsJob;
use App\Models\Alert;
use App\Models\AlertDeliveryLog;
use App\Models\Device;
use App\Models\NotificationChannel;
use App\Models\TopologyLink;
use App\Models\User;
use App\Services\AlertEvaluator;
use App\Services\Notifications\LineMessagingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LineAlertingAndWebhookTest extends TestCase
{
    use RefreshDatabase;

    private function createActiveLineChannel(array $overrides = []): NotificationChannel
    {
        $channel = new NotificationChannel(array_merge([
            'name' => 'NOC IT Group',
            'driver' => 'line_messaging',
            'severities' => ['critical', 'warning'],
            'notify_on_resolved' => true,
            'cooldown_minutes' => 15,
            'quiet_hours_start' => null,
            'quiet_hours_end' => null,
            'bypass_quiet_for_critical' => true,
            'is_active' => true,
        ], $overrides));

        $channel->setConfig([
            'channel_access_token' => 'test_line_oa_access_token_xyz',
            'channel_secret' => 'test_line_channel_secret_abc',
            'target_ids' => ['C11223344556677889900aabbccddeeff'],
        ]);
        $channel->save();

        return $channel;
    }

    public function test_uplink_down_sends_line_flex_with_retry_key_enforces_cooldown_and_sends_resolved(): void
    {
        $this->seed(DatabaseSeeder::class);
        NotificationChannel::query()->delete();
        $channel = $this->createActiveLineChannel();

        Http::fake([
            LineMessagingService::PUSH_ENDPOINT => Http::response(
                ['sentMessages' => [['id' => 'msg-1']]],
                200,
                ['X-Line-Request-Id' => 'line-req-001']
            ),
        ]);

        $uplink = TopologyLink::query()->where('canonical_key', 'lldp:core-dell')->firstOrFail();
        $evaluator = app(AlertEvaluator::class);

        // 1) Trigger Uplink Down
        $result = $evaluator->evaluateTelemetry([
            'timestamp' => now()->toIso8601String(),
            'devices' => [],
            'links' => [
                ['id' => $uplink->id, 'status' => 'down', 'util_pct' => 0, 'lag_member_active' => 0, 'lag_member_total' => 1],
            ],
        ], dispatchImmediately: true);

        $this->assertCount(1, $result['triggered_ids']);

        Http::assertSentCount(1);
        Http::assertSent(function (HttpClientRequest $req) {
            $body = $req->data();
            $msg = $body['messages'][0] ?? [];

            return $req->url() === LineMessagingService::PUSH_ENDPOINT
                && $req->hasHeader('Authorization', 'Bearer test_line_oa_access_token_xyz')
                && ! empty($req->header('X-Line-Retry-Key')[0] ?? '')
                && $body['to'] === 'C11223344556677889900aabbccddeeff'
                && ($msg['type'] ?? '') === 'flex'
                && ($msg['contents']['header']['backgroundColor'] ?? '') === '#EF4444';
        });

        $this->assertDatabaseHas('alert_delivery_logs', [
            'channel_id' => $channel->id,
            'event_type' => 'triggered',
            'status' => 'sent',
            'http_status' => 200,
            'provider_request_id' => 'line-req-001',
        ]);

        // 2) Re-dispatching same alert within 15m cooldown must be skipped without hitting LINE API
        $alertId = $result['triggered_ids'][0];
        DispatchAlertNotificationsJob::dispatchSync('triggered', [$alertId]);
        Http::assertSentCount(1);
        $this->assertDatabaseHas('alert_delivery_logs', [
            'alert_id' => $alertId,
            'channel_id' => $channel->id,
            'status' => 'skipped_cooldown',
        ]);

        // 3) Auto-Resolve after 2 consecutive healthy polls sends Green Resolved Flex
        $evaluator->evaluateTelemetry([
            'devices' => [],
            'links' => [['id' => $uplink->id, 'status' => 'up', 'util_pct' => 5.0, 'lag_member_active' => 1, 'lag_member_total' => 1]],
        ], dispatchImmediately: true);
        $this->assertSame('open', Alert::find($alertId)?->status); // Only 1st recovery poll

        $evaluator->evaluateTelemetry([
            'devices' => [],
            'links' => [['id' => $uplink->id, 'status' => 'up', 'util_pct' => 5.0, 'lag_member_active' => 1, 'lag_member_total' => 1]],
        ], dispatchImmediately: true);

        $this->assertSame('resolved', Alert::find($alertId)?->status);
        Http::assertSentCount(2);
        $this->assertDatabaseHas('alert_delivery_logs', [
            'alert_id' => $alertId,
            'event_type' => 'resolved',
            'status' => 'sent',
        ]);
    }

    public function test_anti_storm_aggregation_combines_multiple_alerts_into_single_summary_flex(): void
    {
        $this->seed(DatabaseSeeder::class);
        NotificationChannel::query()->delete();
        $this->createActiveLineChannel();

        Http::fake([
            LineMessagingService::PUSH_ENDPOINT => Http::response(['sentMessages' => [['id' => 'sum-1']]], 200),
        ]);

        $core = Device::where('name', 'Cisco C1300-24XS')->firstOrFail();
        $dell = Device::where('name', 'DELL X1026P')->firstOrFail();
        $uplink = TopologyLink::where('canonical_key', 'lldp:core-dell')->firstOrFail();

        $evaluator = app(AlertEvaluator::class);
        $res = $evaluator->evaluateTelemetry([
            'devices' => [
                ['id' => $core->id, 'status' => 'down', 'latency_ms' => null],
                ['id' => $dell->id, 'status' => 'down', 'latency_ms' => null],
            ],
            'links' => [
                ['id' => $uplink->id, 'status' => 'down', 'util_pct' => 0, 'lag_member_active' => 0, 'lag_member_total' => 1],
            ],
        ], dispatchImmediately: true);

        $this->assertCount(3, $res['triggered_ids']);

        // Anti-Storm Guard: 3 simultaneous alerts => ONLY 1 Summary Flex Push!
        Http::assertSentCount(1);
        $this->assertDatabaseHas('alert_delivery_logs', [
            'event_type' => 'summary',
            'status' => 'sent',
        ]);
    }

    public function test_quiet_hours_skips_warning_but_delivers_critical_immediately(): void
    {
        $this->seed(DatabaseSeeder::class);
        NotificationChannel::query()->delete();
        $channel = $this->createActiveLineChannel([
            'quiet_hours_start' => '00:00',
            'quiet_hours_end' => '23:59',
            'bypass_quiet_for_critical' => true,
        ]);

        Http::fake([
            LineMessagingService::PUSH_ENDPOINT => Http::response(['sentMessages' => [['id' => 'crit-1']]], 200),
        ]);

        $core = Device::where('name', 'Cisco C1300-24XS')->firstOrFail();

        $warnAlert = Alert::create([
            'fingerprint' => 'lag_degraded:999',
            'device_id' => $core->id,
            'severity' => 'warning',
            'rule_type' => 'lag_degraded',
            'message' => 'LAG warning during quiet hours',
            'status' => 'open',
            'triggered_at' => now(),
        ]);

        DispatchAlertNotificationsJob::dispatchSync('triggered', [$warnAlert->id]);
        Http::assertNothingSent();
        $this->assertDatabaseHas('alert_delivery_logs', [
            'alert_id' => $warnAlert->id,
            'channel_id' => $channel->id,
            'status' => 'skipped_quiet',
        ]);

        $critAlert = Alert::create([
            'fingerprint' => 'device_down:'.$core->id,
            'device_id' => $core->id,
            'severity' => 'critical',
            'rule_type' => 'device_down',
            'message' => 'Core switch critical down during quiet hours',
            'status' => 'open',
            'triggered_at' => now(),
        ]);

        DispatchAlertNotificationsJob::dispatchSync('triggered', [$critAlert->id]);
        Http::assertSentCount(1);
    }

    public function test_line_webhook_validates_hmac_signature_discovers_group_id_and_replies(): void
    {
        $this->createActiveLineChannel();

        Http::fake([
            LineMessagingService::REPLY_ENDPOINT => Http::response([], 200),
        ]);

        $payload = json_encode([
            'events' => [
                [
                    'type' => 'join',
                    'replyToken' => 'reply-tok-12345',
                    'source' => [
                        'type' => 'group',
                        'groupId' => 'C99887766554433221100aabbccddeeff',
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        // 1) Reject forged signature
        $this->call('POST', '/api/webhooks/line', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_LINE_SIGNATURE' => 'forged-invalid-signature',
        ], $payload)->assertStatus(401);

        // 2) Accept authentic HMAC-SHA256 signature
        $validSignature = base64_encode(hash_hmac('sha256', $payload, 'test_line_channel_secret_abc', true));

        $this->call('POST', '/api/webhooks/line', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_LINE_SIGNATURE' => $validSignature,
        ], $payload)
            ->assertOk()
            ->assertJsonPath('discovered_targets.0', 'C99887766554433221100aabbccddeeff');

        $cached = Cache::get(LineWebhookController::DISCOVERED_TARGETS_CACHE_KEY, []);
        $this->assertArrayHasKey('C99887766554433221100aabbccddeeff', $cached);
        Http::assertSentCount(1);
    }

    public function test_admin_can_send_test_line_flex_from_settings_and_record_delivery_log(): void
    {
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@netra.local',
            'role' => 'admin',
            'password' => 'password',
        ]);
        $channel = $this->createActiveLineChannel();

        Http::fake([
            LineMessagingService::PUSH_ENDPOINT => Http::response(
                ['sentMessages' => [['id' => 'test-1']]],
                200,
                ['X-Line-Request-Id' => 'req-test-99']
            ),
        ]);

        $this->actingAs($admin)
            ->postJson("/settings/notifications/{$channel->id}/test")
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertSame(1, AlertDeliveryLog::where('event_type', 'test')->where('status', 'sent')->count());
    }
}
