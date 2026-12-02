<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\ErrorPages;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_component_loads_saved_pages(): void
    {
        $site = Site::factory()->create([
            'error_pages' => [
                403 => '<h1>Denied</h1>',
                404 => '<h1>Missing</h1>',
                502 => '<h1>Bad gateway</h1>',
                503 => '<h1>Back soon</h1>',
                504 => '<h1>Timeout</h1>',
            ],
        ]);

        Livewire::test(ErrorPages::class, ['site' => $site])
            ->assertSet('page403', '<h1>Denied</h1>')
            ->assertSet('page404', '<h1>Missing</h1>')
            ->assertSet('page502', '<h1>Bad gateway</h1>')
            ->assertSet('page503', '<h1>Back soon</h1>')
            ->assertSet('page504', '<h1>Timeout</h1>')
            ->assertSet('page500', '');
    }

    public function test_save_stores_pages_after_daemon_success(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setErrorPages')
            ->with($site->username, [
                404 => '<h1>Custom</h1>',
                502 => '<h1>Gateway down</h1>',
                504 => '<h1>Too slow</h1>',
            ])
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(ErrorPages::class, ['site' => $site])
            ->set('page404', '<h1>Custom</h1>')
            ->set('page502', '<h1>Gateway down</h1>')
            ->set('page504', '<h1>Too slow</h1>')
            ->call('save')
            ->assertSee('Custom error pages saved.');

        $this->assertSame([
            404 => '<h1>Custom</h1>',
            502 => '<h1>Gateway down</h1>',
            504 => '<h1>Too slow</h1>',
        ], $site->fresh()->error_pages);
    }

    public function test_save_keeps_state_when_daemon_fails(): void
    {
        $site = Site::factory()->create(['error_pages' => [404 => 'old']]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setErrorPages')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(ErrorPages::class, ['site' => $site])
            ->set('page404', 'new')
            ->call('save')
            ->assertSee('Could not save error pages.');

        $this->assertSame([404 => 'old'], $site->fresh()->error_pages);
    }
}
