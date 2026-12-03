<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteCloneTest extends TestCase
{
    use RefreshDatabase;

    private DaemonService $daemon;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create()->assignRole('Super Admin');
        $this->headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];

        $this->daemon = $this->createMock(DaemonService::class);
        $this->daemon->method('createSite')->willReturn(true);
        $this->app->instance(DaemonService::class, $this->daemon);
    }

    public function test_clone_creates_new_site_and_copies_files_and_database(): void
    {
        $server = Server::factory()->create();
        $source = Site::factory()->forServer($server)->create([
            'php' => '8.4',
            'basepath' => '/public',
            'php_memory_limit' => '512M',
            'http2' => false,
            'http3' => true,
        ]);

        $this->daemon->expects($this->once())
            ->method('cloneSite')
            ->with($this->callback(function (array $params) use ($source): bool {
                return $params['source_username'] === $source->username
                    && $params['source_db_name'] === $source->username
                    && $params['source_basepath'] === '/public'
                    && $params['db_name'] !== $source->username
                    && $params['username'] !== $source->username
                    && $params['basepath'] === '/public'
                    && $params['php'] === '8.4';
            }))
            ->willReturn(true);

        $response = $this->postJson("/api/sites/{$source->site_id}/clone", [
            'domain' => 'clone.example.com',
        ], $this->headers);

        $response->assertOk();
        $response->assertJsonPath('domain', 'clone.example.com');
        $response->assertJsonPath('cloned_from', $source->site_id);
        $this->assertNotSame($source->username, $response->json('username'));

        $this->assertDatabaseHas('sites', [
            'domain' => 'clone.example.com',
            'server_id' => $server->id,
            'php' => '8.4',
            'basepath' => '/public',
            'php_memory_limit' => '512M',
            'http2' => false,
            'http3' => true,
        ]);
    }

    public function test_clone_uses_custom_domain_php_and_basepath(): void
    {
        $source = Site::factory()->create(['php' => '8.2', 'basepath' => '/public']);

        $this->daemon->expects($this->once())
            ->method('cloneSite')
            ->with($this->callback(fn (array $params): bool => $params['basepath'] === '/app/public' && $params['php'] === '8.3'))
            ->willReturn(true);

        $response = $this->postJson("/api/sites/{$source->site_id}/clone", [
            'domain' => 'other.example.com',
            'php' => '8.3',
            'basepath' => '/app/public',
        ], $this->headers);

        $response->assertOk();
        $this->assertDatabaseHas('sites', [
            'domain' => 'other.example.com',
            'php' => '8.3',
            'basepath' => '/app/public',
        ]);
    }

    public function test_clone_rejects_unknown_site(): void
    {
        $this->postJson('/api/sites/ste_missing/clone', [
            'domain' => 'clone.example.com',
        ], $this->headers)->assertNotFound();
    }

    public function test_clone_rejects_domain_already_on_server(): void
    {
        $server = Server::factory()->create();
        $source = Site::factory()->forServer($server)->create();
        Site::factory()->forServer($server)->create(['domain' => 'taken.example.com']);

        $this->postJson("/api/sites/{$source->site_id}/clone", [
            'domain' => 'taken.example.com',
        ], $this->headers)->assertStatus(409);

        $this->assertSame(2, Site::count());
    }

    public function test_clone_removes_new_site_when_daemon_copy_fails(): void
    {
        $source = Site::factory()->create();

        $this->daemon->expects($this->once())->method('cloneSite')->willReturn(false);
        $this->daemon->expects($this->once())->method('deleteSite');

        $response = $this->postJson("/api/sites/{$source->site_id}/clone", [
            'domain' => 'failed.example.com',
        ], $this->headers);

        $response->assertStatus(500);
        $this->assertDatabaseMissing('sites', ['domain' => 'failed.example.com']);
        $this->assertSame(1, Site::count());
    }

    public function test_clone_rejects_unsafe_basepath(): void
    {
        $source = Site::factory()->create();

        $this->daemon->expects($this->never())->method('cloneSite');

        $this->postJson("/api/sites/{$source->site_id}/clone", [
            'domain' => 'clone.example.com',
            'basepath' => '../etc',
        ], $this->headers)->assertStatus(422);
    }

    public function test_clone_rejects_invalid_domain_before_copy(): void
    {
        $source = Site::factory()->create();

        $this->daemon->expects($this->never())->method('cloneSite');

        $this->postJson("/api/sites/{$source->site_id}/clone", [
            'domain' => 'bad;domain',
        ], $this->headers)->assertStatus(400);
    }

    public function test_clone_rejects_panel_site(): void
    {
        $source = Site::factory()->panel()->create();

        $this->daemon->expects($this->never())->method('cloneSite');

        $this->postJson("/api/sites/{$source->site_id}/clone", [
            'domain' => 'clone.example.com',
        ], $this->headers)->assertStatus(500);

        $this->assertSame(1, Site::count());
    }

    public function test_clone_requires_permission(): void
    {
        $source = Site::factory()->create();
        $customer = User::factory()->create()->assignRole('Customer');

        $this->postJson("/api/sites/{$source->site_id}/clone", [
            'domain' => 'clone.example.com',
        ], ['Authorization' => 'Bearer '.$customer->createToken('test')->plainTextToken])->assertForbidden();
    }
}
