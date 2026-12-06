<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\MigrationRemotePreviewService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MigrationRemotePreviewApiTest extends TestCase
{
    use RefreshDatabase;

    private Server $server;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->server = Server::factory()->create(['default' => true, 'name' => 'Remote Server', 'ip' => '10.0.0.2']);
    }

    /**
     * @return array<string, string>
     */
    private function tokenHeaders(): array
    {
        $user = User::factory()->create();
        $user->assignRole('Super Admin');

        return ['Authorization' => 'Bearer '.$user->createToken('migration-remote-preview')->plainTextToken];
    }

    public function test_preview_remote_reports_counts_without_writing(): void
    {
        $server = $this->server;
        $this->mock(MigrationRemotePreviewService::class, function ($mock) use ($server): void {
            $mock->shouldReceive('preview')->once()
                ->with(
                    $this->callback(fn (Server $arg): bool => $arg->getKey() === $server->getKey()),
                    '/tmp/export.json',
                    'plesk'
                )
                ->andReturn([
                    'success' => true,
                    'source' => 'plesk',
                    'path' => '/tmp/export.json',
                    'dry_run' => true,
                    'estimated_imports' => 4,
                    'breakdown' => ['sites' => 1, 'databases' => 1, 'dns_records' => 1, 'mailboxes' => 1],
                    'domain_conflicts' => [],
                    'dns_conflicts' => [],
                    'preflight' => ['passed' => true],
                ]);
        });

        $response = $this->withHeaders($this->tokenHeaders())
            ->postJson('/api/migrations/preview-remote', [
                'source' => 'plesk',
                'server_id' => $this->server->id,
                'path' => '/tmp/export.json',
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('source', 'plesk')
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('estimated_imports', 4)
            ->assertJsonPath('preflight.passed', true);
        $this->assertDatabaseCount('sites', 0);
        $this->assertDatabaseCount('email_accounts', 0);
    }

    public function test_preview_remote_rejects_unknown_server(): void
    {
        $this->mock(MigrationRemotePreviewService::class, function ($mock): void {
            $mock->shouldNotReceive('preview');
        });

        $this->withHeaders($this->tokenHeaders())
            ->postJson('/api/migrations/preview-remote', [
                'source' => 'plesk',
                'server_id' => 9999,
                'path' => '/tmp/export.json',
            ])
            ->assertStatus(422);

        $this->assertDatabaseCount('sites', 0);
    }

    public function test_preview_remote_rejects_unknown_source(): void
    {
        $this->mock(MigrationRemotePreviewService::class, function ($mock): void {
            $mock->shouldNotReceive('preview');
        });

        $this->withHeaders($this->tokenHeaders())
            ->postJson('/api/migrations/preview-remote', [
                'source' => 'unknown',
                'server_id' => $this->server->id,
                'path' => '/tmp/export.json',
            ])
            ->assertStatus(422);
    }

    public function test_preview_remote_needs_site_create_permission(): void
    {
        $user = User::factory()->create();
        Site::factory()->create(['domain' => 'remote.example.com']);

        $this->withHeaders(['Authorization' => 'Bearer '.$user->createToken('no-role')->plainTextToken])
            ->postJson('/api/migrations/preview-remote', [
                'source' => 'plesk',
                'server_id' => $this->server->id,
                'path' => '/tmp/export.json',
            ])
            ->assertStatus(403);
    }
}
