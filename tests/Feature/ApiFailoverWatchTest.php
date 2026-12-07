<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\User;
use App\Services\FailoverWatchService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiFailoverWatchTest extends TestCase
{
    private User $user;

    private Server $server;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->user = User::factory()->create()->assignRole('Super Admin');
        $this->server = Server::factory()->create();
        $this->headers = ['Authorization' => 'Bearer '.$this->user->createToken('test')->plainTextToken];
    }

    public function test_replica_health_returns_the_watch_result(): void
    {
        $watch = $this->createMock(FailoverWatchService::class);
        $watch->expects($this->once())
            ->method('replicaHealth')
            ->willReturn([
                'replica' => [
                    'state' => 'lagging',
                    'healthy' => true,
                    'lag_seconds' => 90,
                    'last_error' => '',
                    'reason' => 'Replica is running but behind the source.',
                ],
                'checked_at' => '2026-12-07T16:00:00+00:00',
            ]);
        $this->app->instance(FailoverWatchService::class, $watch);

        $this->getJson('/api/servers/'.$this->server->server_id.'/failover-health', $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('server_id', $this->server->server_id)
            ->assertJsonPath('replica.state', 'lagging')
            ->assertJsonPath('replica.lag_seconds', 90);
    }

    public function test_baseline_can_be_saved_and_checked_for_drift(): void
    {
        $url = '/api/servers/'.$this->server->server_id;

        $this->postJson($url.'/drift-baseline', [
            'values' => ['php' => '8.4', 'hostname' => 'web01'],
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('scope', 'server:'.$this->server->server_id)
            ->assertJsonPath('fields.php', '8.4');

        $this->postJson($url.'/drift-check', [
            'values' => ['php' => '8.3', 'hostname' => 'web01'],
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('baseline_found', true)
            ->assertJsonPath('changed', true)
            ->assertJsonPath('changes.0.field', 'php')
            ->assertJsonPath('changes.0.before', '8.4')
            ->assertJsonPath('changes.0.after', '8.3');

        $this->postJson($url.'/drift-check', [
            'values' => ['php' => '8.3', 'hostname' => 'web01'],
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('changed', true);
    }

    public function test_drift_check_without_baseline_reports_no_baseline(): void
    {
        $this->postJson('/api/servers/'.$this->server->server_id.'/drift-check', [
            'values' => ['php' => '8.4'],
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('baseline_found', false)
            ->assertJsonPath('changed', false);
    }

    public function test_invalid_values_are_rejected(): void
    {
        $url = '/api/servers/'.$this->server->server_id;

        $this->postJson($url.'/drift-baseline', ['values' => 'php'], $this->headers)
            ->assertStatus(422)
            ->assertJsonValidationErrors('values');

        $this->postJson($url.'/drift-check', [], $this->headers)
            ->assertStatus(422)
            ->assertJsonValidationErrors('values');
    }

    public function test_customer_cannot_save_a_baseline(): void
    {
        $customer = User::factory()->create()->assignRole('Customer');

        $this->postJson('/api/servers/'.$this->server->server_id.'/drift-baseline', [
            'values' => ['php' => '8.4'],
        ], ['Authorization' => 'Bearer '.$customer->createToken('test')->plainTextToken])
            ->assertStatus(403);
    }

    public function test_unknown_server_returns_404(): void
    {
        $this->getJson('/api/servers/srv_missing/failover-health', $this->headers)
            ->assertStatus(404);
    }

    public function test_authentication_is_required(): void
    {
        $this->getJson('/api/servers/'.$this->server->server_id.'/failover-health')
            ->assertStatus(401);
    }
}
