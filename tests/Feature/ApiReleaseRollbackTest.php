<?php

namespace Tests\Feature;

use App\Models\Deployment;
use App\Models\Site;
use App\Models\User;
use App\Services\RemoteDaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiReleaseRollbackTest extends TestCase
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

    public function test_rollback_points_at_the_previous_release(): void
    {
        $site = Site::factory()->withRepository()->create();
        $releaseDir = '/home/'.$site->username.'/releases/release-20261205-110000.000000000';

        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')->willReturn([
            'success' => true,
            'output' => $releaseDir,
        ]);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/release/rollback", [], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('release_dir', $releaseDir)
            ->assertJsonPath('deployment.status', 'success');

        $this->assertDatabaseHas('deployments', [
            'site_id' => $site->site_id,
            'branch' => 'rollback',
            'status' => 'success',
        ]);
    }

    public function test_rollback_accepts_a_chosen_release_dir(): void
    {
        $site = Site::factory()->withRepository()->create();
        $releaseDir = '/home/'.$site->username.'/releases/release-20261205-100000.000000000';

        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')->willReturnCallback(
            fn ($server, string $action, array $params): array => [
                'success' => $params['release_dir'] === $releaseDir,
                'output' => $releaseDir,
            ]
        );
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/release/rollback", ['release_dir' => $releaseDir], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_rollback_rejects_a_bad_release_dir(): void
    {
        $site = Site::factory()->withRepository()->create();
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/release/rollback", ['release_dir' => '/etc/passwd'], $this->headers)
            ->assertUnprocessable()
            ->assertJsonPath('success', false);

        $this->assertSame(0, Deployment::where('site_id', $site->site_id)->count());
    }

    public function test_rollback_reports_a_failed_daemon_call(): void
    {
        $site = Site::factory()->withRepository()->create();
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')->willReturn([
            'success' => false,
            'error' => 'no previous release',
        ]);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/release/rollback", [], $this->headers)
            ->assertStatus(500)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'no previous release');

        $this->assertDatabaseHas('deployments', [
            'site_id' => $site->site_id,
            'status' => 'failed',
        ]);
    }

    public function test_rollback_requires_authentication(): void
    {
        $site = Site::factory()->withRepository()->create();

        $this->postJson("/api/sites/{$site->site_id}/release/rollback")->assertUnauthorized();
    }
}
