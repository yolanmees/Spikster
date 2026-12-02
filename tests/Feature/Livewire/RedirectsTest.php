<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\Redirects;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RedirectsTest extends TestCase
{
    use RefreshDatabase;

    public function test_component_loads_saved_rules(): void
    {
        $site = Site::factory()->create([
            'redirects' => [['source' => '/old', 'target' => '/new', 'type' => 301]],
        ]);

        Livewire::test(Redirects::class, ['site' => $site])
            ->assertSet('redirects', [['source' => '/old', 'target' => '/new', 'type' => 301]]);
    }

    public function test_add_and_save_sends_rules_to_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setRedirects')
            ->with($site->username, [['source' => '/old', 'target' => '/new', 'type' => 302]])
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Redirects::class, ['site' => $site])
            ->set('newSource', ' /old ')
            ->set('newTarget', '/new')
            ->set('newType', 302)
            ->call('addRedirect')
            ->call('save')
            ->assertSee('Redirects saved.');

        $this->assertSame([['source' => '/old', 'target' => '/new', 'type' => 302]], $site->fresh()->redirects);
    }

    public function test_remove_and_save_clears_rules(): void
    {
        $site = Site::factory()->create([
            'redirects' => [['source' => '/old', 'target' => '/new', 'type' => 301]],
        ]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setRedirects')
            ->with($site->username, [])
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Redirects::class, ['site' => $site])
            ->call('removeRedirect', 0)
            ->call('save')
            ->assertSet('redirects', []);

        $this->assertSame([], $site->fresh()->redirects);
    }

    public function test_invalid_rule_is_not_added(): void
    {
        $site = Site::factory()->create();

        Livewire::test(Redirects::class, ['site' => $site])
            ->set('newSource', '/old; return 200')
            ->set('newTarget', '/new')
            ->call('addRedirect')
            ->assertSet('redirects', [])
            ->assertSee('Invalid redirect source');
    }

    public function test_daemon_failure_keeps_state(): void
    {
        $site = Site::factory()->create([
            'redirects' => [['source' => '/old', 'target' => '/new', 'type' => 301]],
        ]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setRedirects')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Redirects::class, ['site' => $site])
            ->call('removeRedirect', 0)
            ->call('save')
            ->assertSee('Could not save redirects.');

        $this->assertSame([['source' => '/old', 'target' => '/new', 'type' => 301]], $site->fresh()->redirects);
    }
}
