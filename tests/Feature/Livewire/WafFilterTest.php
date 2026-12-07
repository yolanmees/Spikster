<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\WafFilter;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class WafFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_mount_shows_saved_entries(): void
    {
        $site = Site::factory()->create(['waf_blocked_ips' => ['203.0.113.7', '10.0.0.0/8']]);

        Livewire::test(WafFilter::class, ['site' => $site])
            ->assertSet('entries', "203.0.113.7\n10.0.0.0/8")
            ->assertSee('Request filter');
    }

    public function test_save_sets_request_filter(): void
    {
        $site = Site::factory()->create(['waf_blocked_ips' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setSiteWafFilter')
            ->with($site->username, ['203.0.113.7'])
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(WafFilter::class, ['site' => $site])
            ->set('entries', "203.0.113.7\n")
            ->call('save')
            ->assertSet('site.waf_blocked_ips', ['203.0.113.7'])
            ->assertSee('Request filter saved.');
    }

    public function test_save_can_clear_filter(): void
    {
        $site = Site::factory()->create(['waf_blocked_ips' => ['203.0.113.7']]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setSiteWafFilter')
            ->with($site->username, [])
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(WafFilter::class, ['site' => $site])
            ->set('entries', '')
            ->call('save')
            ->assertSet('site.waf_blocked_ips', [])
            ->assertSee('Request filter cleared.');
    }

    public function test_save_shows_invalid_ip_error(): void
    {
        $site = Site::factory()->create(['waf_blocked_ips' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setSiteWafFilter');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(WafFilter::class, ['site' => $site])
            ->set('entries', '203.0.113.7; deny all;')
            ->call('save')
            ->assertSee('Invalid IP address: 203.0.113.7; deny all;');
    }

    public function test_save_keeps_state_when_daemon_fails(): void
    {
        $site = Site::factory()->create(['waf_blocked_ips' => ['198.51.100.2']]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setSiteWafFilter')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(WafFilter::class, ['site' => $site])
            ->set('entries', '203.0.113.7')
            ->call('save')
            ->assertSet('site.waf_blocked_ips', ['198.51.100.2'])
            ->assertSee('Could not update the request filter.');
    }
}
