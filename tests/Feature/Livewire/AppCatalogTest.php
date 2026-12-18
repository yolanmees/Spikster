<?php

namespace Tests\Feature\Livewire;

use App\Jobs\InstallCatalogAppJob;
use App\Livewire\AppCatalog;
use App\Models\Server;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class AppCatalogTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_shows_only_curated_apps(): void
    {
        Livewire::test(AppCatalog::class)
            ->assertSee('WordPress')
            ->assertSee('Static PHP')
            ->assertDontSee('n8n');
    }

    public function test_selecting_wordpress_reveals_admin_fields(): void
    {
        Livewire::test(AppCatalog::class)
            ->call('selectApp', 'wordpress')
            ->assertSet('appKey', 'wordpress')
            ->assertSee('Admin user')
            ->assertSee('Admin password');
    }

    public function test_submit_queues_a_catalog_install(): void
    {
        Queue::fake();
        $server = Server::factory()->create();

        Livewire::test(AppCatalog::class)
            ->call('selectApp', 'wordpress')
            ->set('serverId', (string) $server->id)
            ->set('domain', 'blog.example.test')
            ->set('adminUser', 'admin')
            ->set('adminPassword', 'secret123')
            ->set('adminEmail', 'admin@example.test')
            ->call('submit')
            ->assertHasNoErrors();

        Queue::assertPushed(InstallCatalogAppJob::class, function (InstallCatalogAppJob $job) use ($server): bool {
            return $job->appKey === 'wordpress'
                && $job->data['server_id'] === (string) $server->id
                && $job->data['domain'] === 'blog.example.test'
                && $job->data['admin_user'] === 'admin';
        });
    }

    public function test_wordpress_install_needs_admin_details(): void
    {
        Queue::fake();

        Livewire::test(AppCatalog::class)
            ->call('selectApp', 'wordpress')
            ->set('domain', 'blog.example.test')
            ->call('submit')
            ->assertHasErrors(['adminUser', 'adminPassword', 'adminEmail']);

        Queue::assertNothingPushed();
    }

    public function test_static_app_needs_no_admin_details(): void
    {
        Queue::fake();
        $server = Server::factory()->create();

        Livewire::test(AppCatalog::class)
            ->call('selectApp', 'static-php')
            ->set('serverId', (string) $server->id)
            ->set('domain', 'hello.example.test')
            ->call('submit')
            ->assertHasNoErrors();

        Queue::assertPushed(InstallCatalogAppJob::class, fn (InstallCatalogAppJob $job): bool => $job->appKey === 'static-php');
    }

    public function test_resolve_source_store_when_package_in_snapshot(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'version' => '6.7.0'],
                ],
            ], 200),
        ]);

        $component = Livewire::test(AppCatalog::class)
            ->call('selectApp', 'wordpress');

        $this->assertEquals('store', $component->get('source'));
    }

    public function test_resolve_source_bundled_when_store_offline(): void
    {
        Http::fake([
            '*' => Http::response(null, 500),
        ]);

        $component = Livewire::test(AppCatalog::class)
            ->call('selectApp', 'wordpress');

        $this->assertEquals('bundled', $component->get('source'));
    }

    public function test_resolve_source_unknown_for_unknown_package(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [],
            ], 200),
        ]);

        $component = Livewire::test(AppCatalog::class)
            ->call('selectApp', 'nonexistent');

        $this->assertEquals('unknown', $component->get('source'));
    }
}
