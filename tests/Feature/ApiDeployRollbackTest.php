<?php

namespace Tests\Feature;

use App\Jobs\DeploySite;
use App\Models\Deployment;
use App\Models\Site;
use App\Models\User;
use App\Services\DeploymentService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ApiDeployRollbackTest extends TestCase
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

    private function site(): Site
    {
        return Site::factory()->withRepository()->create();
    }

    private function deployment(Site $site, string $status = 'success', ?string $hash = 'abc1234'): Deployment
    {
        return Deployment::create([
            'site_id' => $site->site_id,
            'server_id' => $site->server_id,
            'status' => $status,
            'branch' => $site->branch,
            'commit_hash' => $hash,
        ]);
    }

    public function test_deploy_queues_a_deployment(): void
    {
        Queue::fake();
        $site = $this->site();

        $this->postJson("/api/sites/{$site->site_id}/deploy", [], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Deployment queued');

        Queue::assertPushed(DeploySite::class, fn (DeploySite $job): bool => $job->deployment->site_id === $site->site_id);
        $this->assertSame('pending', Deployment::where('site_id', $site->site_id)->firstOrFail()->status);
    }

    public function test_deploy_rejects_a_site_without_repository(): void
    {
        Queue::fake();
        $site = Site::factory()->create();

        $this->postJson("/api/sites/{$site->site_id}/deploy", [], $this->headers)
            ->assertUnprocessable()
            ->assertJsonPath('success', false);

        Queue::assertNothingPushed();
    }

    public function test_history_returns_deployments_for_this_site(): void
    {
        $site = $this->site();
        $deployment = $this->deployment($site);
        $otherSite = $this->site();
        $this->deployment($otherSite, 'failed', 'deadbeef');

        $this->getJson("/api/sites/{$site->site_id}/deployments", $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'deployments')
            ->assertJsonPath('deployments.0.id', $deployment->id)
            ->assertJsonPath('deployments.0.commit_hash', 'abc1234');
    }

    public function test_rollback_queues_a_rollback_after_a_successful_deployment(): void
    {
        Queue::fake();
        $site = $this->site();
        $deployment = $this->deployment($site);
        $service = $this->createMock(DeploymentService::class);
        $service->expects($this->once())->method('rollback')->with($this->callback(fn ($arg): bool => $arg instanceof Site && $arg->site_id === $site->site_id), 'abc1234')->willReturn(true);
        $this->app->instance(DeploymentService::class, $service);

        $this->postJson("/api/sites/{$site->site_id}/deployments/{$deployment->id}/rollback", [], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Rollback queued');

        Queue::assertPushed(DeploySite::class, fn (DeploySite $job): bool => $job->deployment->commit_hash === 'abc1234'
            && $job->deployment->status === 'pending'
            && $job->deployment->site_id === $site->site_id);
    }

    public function test_rollback_rejects_a_failed_deployment(): void
    {
        Queue::fake();
        $site = $this->site();
        $deployment = $this->deployment($site, 'failed');
        $service = $this->createMock(DeploymentService::class);
        $service->expects($this->never())->method('rollback');
        $this->app->instance(DeploymentService::class, $service);

        $this->postJson("/api/sites/{$site->site_id}/deployments/{$deployment->id}/rollback", [], $this->headers)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Can only rollback to a successful deployment');

        Queue::assertNothingPushed();
    }

    public function test_rollback_rejects_a_deployment_without_commit(): void
    {
        Queue::fake();
        $site = $this->site();
        $deployment = $this->deployment($site, 'success', null);
        $service = $this->createMock(DeploymentService::class);
        $service->expects($this->never())->method('rollback');
        $this->app->instance(DeploymentService::class, $service);

        $this->postJson("/api/sites/{$site->site_id}/deployments/{$deployment->id}/rollback", [], $this->headers)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Deployment has no commit hash to rollback to');

        Queue::assertNothingPushed();
    }

    public function test_rollback_rejects_a_deployment_from_another_site(): void
    {
        Queue::fake();
        $site = $this->site();
        $otherSite = $this->site();
        $deployment = $this->deployment($otherSite);
        $service = $this->createMock(DeploymentService::class);
        $service->expects($this->never())->method('rollback');
        $this->app->instance(DeploymentService::class, $service);

        $this->postJson("/api/sites/{$site->site_id}/deployments/{$deployment->id}/rollback", [], $this->headers)
            ->assertNotFound();

        Queue::assertNothingPushed();
    }

    public function test_deploy_endpoints_require_authentication(): void
    {
        $site = $this->site();

        $this->postJson("/api/sites/{$site->site_id}/deploy")->assertUnauthorized();
        $this->getJson("/api/sites/{$site->site_id}/deployments")->assertUnauthorized();
    }
}
