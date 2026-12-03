<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\TlsVersion;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TlsVersionTest extends TestCase
{
    use RefreshDatabase;

    public function test_set_updates_tls_version_for_site(): void
    {
        $site = Site::factory()->create(['min_tls_version' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setMinTlsVersion')
            ->with($site->username, '1.3')
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(TlsVersion::class, ['site' => $site])
            ->call('set', '1.3')
            ->assertSet('site.min_tls_version', '1.3')
            ->assertSee('Minimum TLS version is now 1.3.');
    }

    public function test_empty_value_resets_to_default(): void
    {
        $site = Site::factory()->create(['min_tls_version' => '1.2']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setMinTlsVersion')
            ->with($site->username, null)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(TlsVersion::class, ['site' => $site])
            ->call('set', '')
            ->assertSet('site.min_tls_version', null)
            ->assertSee('TLS version is back to the nginx default.');
    }

    public function test_set_keeps_state_when_daemon_fails(): void
    {
        $site = Site::factory()->create(['min_tls_version' => '1.2']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setMinTlsVersion')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(TlsVersion::class, ['site' => $site])
            ->call('set', '1.3')
            ->assertSet('site.min_tls_version', '1.2')
            ->assertSee('Could not update TLS version.');
    }

    public function test_unsupported_value_is_ignored(): void
    {
        $site = Site::factory()->create(['min_tls_version' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setMinTlsVersion');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(TlsVersion::class, ['site' => $site])
            ->call('set', '1.1')
            ->assertSet('site.min_tls_version', null)
            ->assertSee('Unsupported TLS version.');
    }
}
