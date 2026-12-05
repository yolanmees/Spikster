<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\RemoteDaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiReleaseActivationTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');
        $this->headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];
    }

    public function test_activate_sends_both_daemon_calls_and_returns_the_release(): void
    {
        $site = Site::factory()->withRepository()->withPhp('8.4')->create();
        $releaseDir = '/home/'.$site->username.'/releases/release-20261205-120000.000000000';

        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->exactly(2))->method('send')->willReturnCallback(
            fn ($server, string $action, array $params): array => $action === 'site.release-activate'
                ? ['success' => true, 'output' => $releaseDir]
                : ['success' => true, 'output' => 'release root updated']
        );
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/release/activate", [], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('release_dir', $releaseDir)
            ->assertJsonPath('deployment.status', 'success');

        $this->assertDatabaseHas('deployments', [
            'site_id' => $site->site_id,
            'status' => 'success',
        ]);
    }

    public function test_activate_requires_authentication(): void
    {
        $site = Site::factory()->withRepository()->create();

        $this->postJson("/api/sites/{$site->site_id}/release/activate")->assertUnauthorized();
    }

    public function test_activate_rejects_a_bad_branch(): void
    {
        $site = Site::factory()->withRepository()->create();

        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/release/activate", ['branch' => 'main; id'], $this->headers)
            ->assertUnprocessable();
    }

    public function test_activate_reports_a_failed_build(): void
    {
        $site = Site::factory()->withRepository()->create();

        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')->willReturn([
            'success' => false,
            'error' => 'build failed',
        ]);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/release/activate", [], $this->headers)
            ->assertStatus(500)
            ->assertJsonPath('success', false);

        $this->assertDatabaseHas('deployments', [
            'site_id' => $site->site_id,
            'status' => 'failed',
        ]);
    }
}
