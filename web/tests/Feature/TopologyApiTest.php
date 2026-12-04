<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TopologyApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_topology_page_and_api_return_complete_graph_summary_nodes_edges_and_unplaced(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@netra.local')->firstOrFail();

        $this->actingAs($admin)
            ->get('/topology')
            ->assertOk();

        $response = $this->actingAs($admin)
            ->getJson('/api/topology')
            ->assertOk()
            ->assertJsonStructure([
                'summary' => [
                    'total_devices',
                    'placed_devices',
                    'total_links',
                    'uplink_links',
                    'down_links',
                    'problem_links',
                    'down_devices',
                    'unplaced_devices',
                    'estimated_devices',
                    'estimated_links',
                    'external_devices',
                    'layout_saved_by',
                    'last_updated_at',
                ],
                'nodes',
                'edges',
                'unplaced_devices',
            ]);

        $this->assertSame(18, $response->json('summary.total_devices'));
        $this->assertSame(16, $response->json('summary.total_links'));
        $this->assertSame(1, $response->json('summary.unplaced_devices'));
        $this->assertSame(2, $response->json('summary.estimated_links'));
        $this->assertSame(1, $response->json('summary.down_links'));
        $this->assertSame('IP-Phone-NOC-101', $response->json('unplaced_devices.0.name'));
    }

    public function test_shared_topology_layout_can_be_saved_and_persisted_for_all_users(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@netra.local')->firstOrFail();
        $core = Device::where('name', 'Cisco C1300-24XS')->firstOrFail();
        $dell = Device::where('name', 'DELL X1026P')->firstOrFail();

        $this->actingAs($admin)
            ->postJson('/api/topology/layout', [
                'map_key' => 'default',
                'positions' => [
                    ['device_id' => $core->id, 'pos_x' => 612.5, 'pos_y' => 288.0],
                    ['device_id' => $dell->id, 'pos_x' => 940.25, 'pos_y' => 310.5],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('saved_count', 2)
            ->assertJsonPath('layout_saved_by', 'Admin');

        $graph = $this->actingAs($admin)->getJson('/api/topology')->assertOk();
        $nodes = collect($graph->json('nodes'));

        $coreNode = $nodes->firstWhere('device_id', $core->id);
        $dellNode = $nodes->firstWhere('device_id', $dell->id);

        $this->assertEquals(612.5, $coreNode['pos_x']);
        $this->assertEquals(288.0, $coreNode['pos_y']);
        $this->assertEquals(940.25, $dellNode['pos_x']);
        $this->assertEquals(310.5, $dellNode['pos_y']);
    }
}
