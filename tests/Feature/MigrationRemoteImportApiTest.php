<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\MigrationRemotePreviewService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MigrationRemoteImportApiTest extends TestCase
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

        return ['Authorization' => 'Bearer '.$user->createToken('migration-remote-import')->plainTextToken];
    }

    public function test_import_remote_returns_the_import_result(): void
    {
        $server = $this->server;
        $this->mock(MigrationRemotePreviewService::class, function ($mock) use ($server): void {
            $mock->shouldReceive('import')->once()
                ->with(
                    $this->callback(fn (Server $arg): bool => $arg->getKey() === $server->getKey()),
                    '/tmp/export.json',
                    'plesk'
                )
                ->andReturn([
                    'success' => true,
                    'source' => 'plesk',
                    'path' => '/tmp/export.json',
                    'dry_run' => false,
                    'completed' => true,
                    'success_count' => 4,
                    'fail_count' => 0,
                    'log' => [],
                ]);
        });

        $this->withHeaders($this->tokenHeaders())
            ->postJson('/api/migrations/import-remote', [
                'source' => 'plesk',
                'server_id' => $this->server->id,
                'path' => '/tmp/export.json',
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('source', 'plesk')
            ->assertJsonPath('path', '/tmp/export.json')
            ->assertJsonPath('dry_run', false)
            ->assertJsonPath('success_count', 4);
    }

    public function test_import_remote_rejects_unknown_server(): void
    {
        $this->mock(MigrationRemotePreviewService::class, function ($mock): void {
            $mock->shouldNotReceive('import');
        });

        $this->withHeaders($this->tokenHeaders())
            ->postJson('/api/migrations/import-remote', [
                'source' => 'plesk',
                'server_id' => 9999,
                'path' => '/tmp/export.json',
            ])
            ->assertStatus(422);
    }

    public function test_import_remote_rejects_unknown_source_and_missing_path(): void
    {
        $this->mock(MigrationRemotePreviewService::class, function ($mock): void {
            $mock->shouldNotReceive('import');
        });

        $this->withHeaders($this->tokenHeaders())
            ->postJson('/api/migrations/import-remote', [
                'source' => 'unknown',
                'server_id' => $this->server->id,
                'path' => '/tmp/export.json',
            ])
            ->assertStatus(422);

        $this->withHeaders($this->tokenHeaders())
            ->postJson('/api/migrations/import-remote', [
                'source' => 'plesk',
                'server_id' => $this->server->id,
            ])
            ->assertStatus(422);
    }

    public function test_import_remote_needs_site_create_permission(): void
    {
        $user = User::factory()->create();
        Site::factory()->create(['domain' => 'remote.example.com']);

        $this->withHeaders(['Authorization' => 'Bearer '.$user->createToken('no-role')->plainTextToken])
            ->postJson('/api/migrations/import-remote', [
                'source' => 'plesk',
                'server_id' => $this->server->id,
                'path' => '/tmp/export.json',
            ])
            ->assertStatus(403);
    }
}
