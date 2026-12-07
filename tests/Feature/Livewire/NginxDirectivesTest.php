<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\NginxDirectives;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class NginxDirectivesTest extends TestCase
{
    use RefreshDatabase;

    public function test_add_and_save_stores_the_directive(): void
    {
        $site = Site::factory()->create(['nginx_directives' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setNginxDirectives')
            ->with($site->username, [['directive' => 'client_max_body_size', 'value' => '10M']])
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(NginxDirectives::class, ['site' => $site])
            ->set('newDirective', 'client_max_body_size')
            ->set('newValue', ' 10M ')
            ->call('addDirective')
            ->assertSee('Directive added.')
            ->call('save')
            ->assertSet('site.nginx_directives', [['directive' => 'client_max_body_size', 'value' => '10M']])
            ->assertSee('Directives saved.');
    }

    public function test_remove_and_save_clears_the_directives(): void
    {
        $site = Site::factory()->create(['nginx_directives' => [['directive' => 'autoindex', 'value' => 'on']]]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setNginxDirectives')
            ->with($site->username, [])
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(NginxDirectives::class, ['site' => $site])
            ->call('removeDirective', 0)
            ->call('save')
            ->assertSet('site.nginx_directives', [])
            ->assertSee('Directives saved.');
    }

    public function test_invalid_directive_is_not_sent_to_daemon(): void
    {
        $site = Site::factory()->create(['nginx_directives' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setNginxDirectives');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(NginxDirectives::class, ['site' => $site])
            ->set('newDirective', 'add_header')
            ->set('newValue', 'X-Test on')
            ->call('addDirective')
            ->assertSee('not allowed');
    }

    public function test_duplicate_directive_is_rejected(): void
    {
        $site = Site::factory()->create(['nginx_directives' => [['directive' => 'autoindex', 'value' => 'on']]]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setNginxDirectives');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(NginxDirectives::class, ['site' => $site])
            ->set('newDirective', 'autoindex')
            ->set('newValue', 'off')
            ->call('addDirective')
            ->assertSee('already exists');
    }

    public function test_daemon_failure_keeps_the_saved_directives(): void
    {
        $site = Site::factory()->create(['nginx_directives' => [['directive' => 'autoindex', 'value' => 'on']]]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())->method('setNginxDirectives')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(NginxDirectives::class, ['site' => $site])
            ->set('newValue', '10M')
            ->call('addDirective')
            ->call('save')
            ->assertSee('Could not save directives.')
            ->assertSet('site.nginx_directives', [['directive' => 'autoindex', 'value' => 'on']]);
    }

    public function test_view_shows_only_allowed_directives(): void
    {
        $site = Site::factory()->create(['nginx_directives' => null]);

        Livewire::test(NginxDirectives::class, ['site' => $site])
            ->assertSee('client_max_body_size')
            ->assertSee('server_tokens')
            ->assertDontSee('add_header');
    }
}
