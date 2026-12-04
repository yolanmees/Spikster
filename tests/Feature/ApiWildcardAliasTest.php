<?php

namespace Tests\Feature;

use App\Models\Alias;
use App\Models\Domain;
use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiWildcardAliasTest extends TestCase
{
    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');
        $this->headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];
    }

    public function test_wildcard_alias_is_created_for_a_site(): void
    {
        $site = Site::factory()->create([
            'domain' => 'example.com',
            'username' => 'webuser',
            'php' => '8.4',
            'basepath' => '/public',
        ]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('createAlias')
            ->with('*.example.com', 'webuser', '8.4', '/public')
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/aliases", [
            'domain' => '*.Example.Com',
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('domain', '*.example.com');

        $this->assertDatabaseHas('aliases', [
            'site_id' => $site->id,
            'domain' => '*.example.com',
        ]);
        $this->assertDatabaseHas('domains', [
            'domain' => '*.example.com',
            'is_primary' => false,
        ]);
    }

    public function test_normal_alias_still_works(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com', 'username' => 'webuser']);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('createAlias')
            ->with('www.example.com', 'webuser', $site->php, '/public')
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/aliases", [
            'domain' => 'WWW.Example.com',
        ], $this->headers)->assertOk()->assertJsonPath('domain', 'www.example.com');
    }

    public function test_invalid_alias_domain_is_rejected_without_daemon_call(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com']);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('createAlias');
        $this->app->instance(DaemonService::class, $daemon);

        foreach (['*.com', '*.*.example.com', 'www.*.example.com', 'bad;domain'] as $domain) {
            $this->postJson("/api/sites/{$site->site_id}/aliases", [
                'domain' => $domain,
            ], $this->headers)->assertStatus(400);
        }

        $this->assertDatabaseCount('aliases', 0);
        $this->assertDatabaseCount('domains', 0);
    }

    public function test_duplicate_wildcard_alias_is_rejected(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com', 'username' => 'webuser']);
        Alias::factory()->forSite($site)->create(['domain' => '*.example.com']);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('createAlias');
        $this->app->instance(DaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/aliases", [
            'domain' => '*.example.com',
        ], $this->headers)->assertStatus(409);
    }

    public function test_wildcard_alias_is_listed_and_deleted(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com', 'username' => 'webuser']);
        $alias = Alias::factory()->forSite($site)->create(['domain' => '*.example.com']);
        Domain::factory()->create([
            'domain_id' => $alias->alias_id,
            'domain' => '*.example.com',
            'server_id' => $site->server->server_id,
            'site_id' => $site->site_id,
        ]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('deleteAlias')
            ->with('*.example.com')
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        $this->getJson("/api/sites/{$site->site_id}/aliases", $this->headers)
            ->assertOk()
            ->assertJsonFragment(['domain' => '*.example.com']);

        $this->deleteJson("/api/sites/{$site->site_id}/aliases/{$alias->alias_id}", [], $this->headers)
            ->assertOk();

        $this->assertDatabaseMissing('aliases', ['alias_id' => $alias->alias_id]);
        $this->assertSoftDeleted('domains', ['domain_id' => $alias->alias_id]);
    }
}
