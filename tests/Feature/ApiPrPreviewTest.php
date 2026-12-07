<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\RemoteDaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiPrPreviewTest extends TestCase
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

    public function test_create_sends_the_checked_daemon_call_and_returns_a_url(): void
    {
        $site = Site::factory()->withRepository()->withPhp('8.4')->create([
            'username' => 'webuser',
            'build_command' => 'npm run build',
            'publish_dir' => 'dist',
        ]);

        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')->with(
            $this->anything(),
            'site.pr-preview-create',
            $this->callback(fn (array $params): bool => $params['pull_request'] === '42'
                && $params['port'] === '42'
                && $params['branch'] === 'feature/my-change'
                && $params['publish_dir'] === 'dist'
                && $params['build_command'] === 'npm run build')
        )->willReturn(['success' => true, 'output' => '/home/'.$site->username.'/previews/pr-42/dist']);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/preview/pr", [
            'pull_request' => 42,
            'branch' => 'feature/my-change',
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('url', 'http://'.$site->server->ip.':8242/');
    }

    public function test_remove_sends_the_daemon_call(): void
    {
        $site = Site::factory()->withRepository()->create(['username' => 'webuser']);

        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')->with(
            $this->anything(),
            'site.pr-preview-remove',
            ['username' => $site->username, 'pull_request' => '42']
        )->willReturn(['success' => true, 'output' => 'preview removed']);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->deleteJson("/api/sites/{$site->site_id}/preview/pr/42", [], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_create_requires_authentication(): void
    {
        $site = Site::factory()->withRepository()->create(['username' => 'webuser']);

        $this->postJson("/api/sites/{$site->site_id}/preview/pr", ['pull_request' => 42])->assertUnauthorized();
    }

    public function test_create_rejects_a_large_pull_request(): void
    {
        $site = Site::factory()->withRepository()->create(['username' => 'webuser']);

        $this->postJson("/api/sites/{$site->site_id}/preview/pr", ['pull_request' => 100], $this->headers)
            ->assertUnprocessable();
    }

    public function test_create_reports_a_failed_daemon_call(): void
    {
        $site = Site::factory()->withRepository()->create(['username' => 'webuser']);

        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')->willReturn([
            'success' => false,
            'error' => 'build failed',
        ]);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/preview/pr", ['pull_request' => 7], $this->headers)
            ->assertStatus(500)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'build failed');
    }
}
