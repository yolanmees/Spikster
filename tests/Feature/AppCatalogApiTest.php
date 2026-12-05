<?php

namespace Tests\Feature;

use App\Jobs\InstallCatalogAppJob;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AppCatalogApiTest extends TestCase
{
    private User $user;

    /** @var array<string, string> */
    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->user = User::factory()->create();
        $this->user->assignRole('Super Admin');
        $this->headers = ['Authorization' => 'Bearer '.$this->user->createToken('app-catalog-test')->plainTextToken];
    }

    public function test_requires_a_token(): void
    {
        $this->getJson('/api/apps')->assertUnauthorized();
        $this->postJson('/api/apps/wordpress/install', [])->assertUnauthorized();
    }

    public function test_lists_only_curated_apps(): void
    {
        $apps = $this->withHeaders($this->headers)
            ->getJson('/api/apps')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->json('apps');

        $this->assertSame(['wordpress', 'static-php'], array_column($apps, 'key'));
        $this->assertSame('CMS', $apps[0]['category']);
    }

    public function test_queues_a_wordpress_install(): void
    {
        Queue::fake();
        $server = Server::factory()->create(['status' => 1]);

        $this->withHeaders($this->headers)
            ->postJson('/api/apps/wordpress/install', [
                'server_id' => $server->server_id,
                'domain' => 'blog.example.test',
                'admin_user' => 'admin',
                'admin_password' => 'secret123',
                'admin_email' => 'admin@example.test',
            ])
            ->assertAccepted()
            ->assertJsonPath('success', true)
            ->assertJsonPath('app', 'wordpress');

        Queue::assertPushed(InstallCatalogAppJob::class, function (InstallCatalogAppJob $job): bool {
            return $job->appKey === 'wordpress'
                && $job->data['domain'] === 'blog.example.test'
                && $job->data['admin_user'] === 'admin'
                && $job->userId === $this->user->id;
        });
    }

    public function test_rejects_missing_admin_details_for_wordpress(): void
    {
        Queue::fake();
        $server = Server::factory()->create(['status' => 1]);

        $this->withHeaders($this->headers)
            ->postJson('/api/apps/wordpress/install', [
                'server_id' => $server->server_id,
                'domain' => 'blog.example.test',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['admin_user', 'admin_password', 'admin_email']);

        Queue::assertNothingPushed();
    }

    public function test_returns_not_found_for_an_unknown_app(): void
    {
        $this->withHeaders($this->headers)
            ->postJson('/api/apps/missing/install', [])
            ->assertNotFound()
            ->assertJsonPath('success', false);
    }

    public function test_rejects_a_taken_domain(): void
    {
        Queue::fake();
        $server = Server::factory()->create(['status' => 1]);
        Site::factory()->create(['domain' => 'blog.example.test']);

        $this->withHeaders($this->headers)
            ->postJson('/api/apps/wordpress/install', [
                'server_id' => $server->server_id,
                'domain' => 'blog.example.test',
                'admin_user' => 'admin',
                'admin_password' => 'secret123',
                'admin_email' => 'admin@example.test',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['domain']);

        Queue::assertNothingPushed();
    }
}
