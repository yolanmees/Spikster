<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\HttpHeaders;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class HttpHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_add_and_save_stores_the_header(): void
    {
        $site = Site::factory()->create(['http_headers' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setHttpHeaders')
            ->with($site->username, [['name' => 'X-Frame-Options', 'value' => 'SAMEORIGIN']])
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(HttpHeaders::class, ['site' => $site])
            ->set('newName', ' X-Frame-Options ')
            ->set('newValue', ' SAMEORIGIN ')
            ->call('addHeader')
            ->assertSee('Header added.')
            ->call('save')
            ->assertSet('site.http_headers', [['name' => 'X-Frame-Options', 'value' => 'SAMEORIGIN']])
            ->assertSee('Headers saved.');
    }

    public function test_remove_and_save_clears_the_header(): void
    {
        $site = Site::factory()->create(['http_headers' => [['name' => 'X-Test', 'value' => 'on']]]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setHttpHeaders')
            ->with($site->username, [])
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(HttpHeaders::class, ['site' => $site])
            ->call('removeHeader', 0)
            ->call('save')
            ->assertSet('site.http_headers', [])
            ->assertSee('Headers saved.');
    }

    public function test_invalid_header_is_not_sent_to_daemon(): void
    {
        $site = Site::factory()->create(['http_headers' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setHttpHeaders');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(HttpHeaders::class, ['site' => $site])
            ->set('newName', 'X-Test; deny all')
            ->set('newValue', 'on')
            ->call('addHeader')
            ->assertSee('Invalid header name');
    }

    public function test_reserved_header_is_not_sent_to_daemon(): void
    {
        $site = Site::factory()->create(['http_headers' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setHttpHeaders');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(HttpHeaders::class, ['site' => $site])
            ->set('newName', 'strict-transport-security')
            ->set('newValue', 'max-age=1')
            ->call('addHeader')
            ->assertSee('managed by the security settings');
    }

    public function test_duplicate_header_is_rejected(): void
    {
        $site = Site::factory()->create(['http_headers' => [['name' => 'X-Test', 'value' => 'on']]]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setHttpHeaders');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(HttpHeaders::class, ['site' => $site])
            ->set('newName', 'x-test')
            ->set('newValue', 'off')
            ->call('addHeader')
            ->assertSee('already exists');
    }

    public function test_daemon_failure_keeps_old_headers(): void
    {
        $site = Site::factory()->create(['http_headers' => [['name' => 'X-Test', 'value' => 'on']]]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setHttpHeaders')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(HttpHeaders::class, ['site' => $site])
            ->set('newName', 'X-New')
            ->set('newValue', 'on')
            ->call('addHeader')
            ->call('save')
            ->assertSet('site.http_headers', [['name' => 'X-Test', 'value' => 'on']])
            ->assertSee('Could not save headers.');
    }
}
