<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\Site;
use App\Models\SiteDeployKey;
use App\Models\User;
use App\Services\DeployKeyService;
use App\Services\RemoteDaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiSiteDeployKeyTest extends TestCase
{
    use RefreshDatabase;

    private const PUBLIC_KEY = 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIJO7V9hMdkC1IitmoZpbRcf4wKgCk75isJmqaxGXBSFk spikster:test';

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
        return Site::factory()->create();
    }

    public function test_show_returns_no_key_for_a_new_site(): void
    {
        $site = $this->site();

        $this->getJson("/api/sites/{$site->site_id}/deploy-key", $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('public_key', null);
    }

    public function test_generate_stores_the_public_key_from_the_daemon(): void
    {
        $site = $this->site();
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')->with(
            $this->callback(fn (Server $server): bool => $server->id === $site->server_id),
            'site.deploy-key-generate',
            ['username' => $site->username]
        )->willReturn(['success' => true, 'output' => self::PUBLIC_KEY."\n"]);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/deploy-key", [], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('public_key', self::PUBLIC_KEY);

        $key = SiteDeployKey::where('site_id', $site->site_id)->firstOrFail();
        $this->assertSame(self::PUBLIC_KEY, $key->public_key);
        $this->assertSame(DeployKeyService::fingerprint(self::PUBLIC_KEY), $key->fingerprint);
    }

    public function test_generate_keeps_an_existing_key(): void
    {
        $site = $this->site();
        SiteDeployKey::create([
            'site_id' => $site->site_id,
            'public_key' => self::PUBLIC_KEY,
            'fingerprint' => DeployKeyService::fingerprint(self::PUBLIC_KEY),
        ]);
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/deploy-key", [], $this->headers)
            ->assertOk()
            ->assertJsonPath('message', 'Deploy key already exists.')
            ->assertJsonPath('public_key', self::PUBLIC_KEY);

        $this->assertSame(1, SiteDeployKey::where('site_id', $site->site_id)->count());
    }

    public function test_generate_reports_a_failed_daemon_call(): void
    {
        $site = $this->site();
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->method('send')->willReturn(['success' => false, 'error' => 'ssh-keygen failed']);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/deploy-key", [], $this->headers)
            ->assertStatus(500)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'ssh-keygen failed');

        $this->assertSame(0, SiteDeployKey::count());
    }

    public function test_generate_rejects_an_invalid_public_key(): void
    {
        $site = $this->site();
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->method('send')->willReturn(['success' => true, 'output' => 'not a key']);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/deploy-key", [], $this->headers)
            ->assertStatus(500)
            ->assertJsonPath('success', false);

        $this->assertSame(0, SiteDeployKey::count());
    }

    public function test_remove_deletes_the_key_on_the_server_and_in_the_panel(): void
    {
        $site = $this->site();
        SiteDeployKey::create([
            'site_id' => $site->site_id,
            'public_key' => self::PUBLIC_KEY,
            'fingerprint' => DeployKeyService::fingerprint(self::PUBLIC_KEY),
        ]);
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')->with(
            $this->anything(),
            'site.deploy-key-remove',
            ['username' => $site->username]
        )->willReturn(['success' => true, 'output' => 'deploy key removed']);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->deleteJson("/api/sites/{$site->site_id}/deploy-key", [], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame(0, SiteDeployKey::where('site_id', $site->site_id)->count());
    }

    public function test_key_from_another_site_is_not_returned(): void
    {
        $site = $this->site();
        $other = $this->site();
        SiteDeployKey::create([
            'site_id' => $other->site_id,
            'public_key' => self::PUBLIC_KEY,
            'fingerprint' => DeployKeyService::fingerprint(self::PUBLIC_KEY),
        ]);

        $this->getJson("/api/sites/{$site->site_id}/deploy-key", $this->headers)
            ->assertOk()
            ->assertJsonPath('public_key', null);
    }
}
