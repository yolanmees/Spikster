<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\RequestTimeout;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RequestTimeoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_save_stores_the_request_timeout(): void
    {
        $site = Site::factory()->create(['request_timeout' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setRequestTimeout')
            ->with($site->username, 120)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(RequestTimeout::class, ['site' => $site])
            ->set('timeout', ' 120s ')
            ->call('save')
            ->assertSet('site.request_timeout', 120)
            ->assertSee('Request timeout saved.');
    }

    public function test_empty_timeout_resets_to_default(): void
    {
        $site = Site::factory()->create(['request_timeout' => 300]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setRequestTimeout')
            ->with($site->username, 0)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(RequestTimeout::class, ['site' => $site])
            ->set('timeout', '')
            ->call('save')
            ->assertSet('site.request_timeout', null)
            ->assertSee('Request timeout reset to the nginx default.');
    }

    public function test_invalid_timeout_is_not_sent_to_daemon(): void
    {
        $site = Site::factory()->create(['request_timeout' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setRequestTimeout');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(RequestTimeout::class, ['site' => $site])
            ->set('timeout', '120; deny all;')
            ->call('save')
            ->assertSet('site.request_timeout', null)
            ->assertSee('Use a whole number of seconds');
    }

    public function test_daemon_failure_keeps_old_timeout(): void
    {
        $site = Site::factory()->create(['request_timeout' => 120]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setRequestTimeout')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(RequestTimeout::class, ['site' => $site])
            ->set('timeout', '60')
            ->call('save')
            ->assertSet('site.request_timeout', 120)
            ->assertSee('Could not update request timeout.');
    }

    public function test_preset_fills_the_timeout_field(): void
    {
        $site = Site::factory()->create(['request_timeout' => null]);

        Livewire::test(RequestTimeout::class, ['site' => $site])
            ->call('usePreset', '300s')
            ->assertSet('timeout', '300')
            ->call('usePreset', 'default')
            ->assertSet('timeout', '');
    }
}
