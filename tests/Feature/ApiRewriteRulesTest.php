<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiRewriteRulesTest extends TestCase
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

    public function test_index_returns_saved_rules(): void
    {
        $site = Site::factory()->create(['rewrite_rules' => [['source' => '/old', 'target' => '/new']]]);

        $this->getJson("/api/sites/{$site->site_id}/rewrite-rules", $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('rules.0.source', '/old')
            ->assertJsonPath('rules.0.target', '/new');
    }

    public function test_update_saves_rules_through_the_service(): void
    {
        $site = Site::factory()->create(['rewrite_rules' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setRewriteRules')
            ->with($site->username, [['source' => '/old', 'target' => '/new']])
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        $this->putJson("/api/sites/{$site->site_id}/rewrite-rules", [
            'rules' => [['source' => '/old', 'target' => '/new']],
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Rewrite rules saved.')
            ->assertJsonPath('rules.0.target', '/new');
    }

    public function test_update_rejects_unsafe_rules(): void
    {
        $site = Site::factory()->create(['rewrite_rules' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setRewriteRules');
        $this->app->instance(DaemonService::class, $daemon);

        $this->putJson("/api/sites/{$site->site_id}/rewrite-rules", [
            'rules' => [['source' => '$uri', 'target' => '/new']],
        ], $this->headers)
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Invalid source path: $uri');

        $this->assertNull($site->fresh()->rewrite_rules);
    }

    public function test_update_reports_daemon_failure(): void
    {
        $site = Site::factory()->create(['rewrite_rules' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setRewriteRules')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        $this->putJson("/api/sites/{$site->site_id}/rewrite-rules", [
            'rules' => [['source' => '/old', 'target' => '/new']],
        ], $this->headers)
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertNull($site->fresh()->rewrite_rules);
    }
}
