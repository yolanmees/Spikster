<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\NginxUploadLimit;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class NginxUploadLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_save_stores_the_upload_limit(): void
    {
        $site = Site::factory()->create(['nginx_upload_limit' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setNginxUploadLimit')
            ->with($site->username, '64M')
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(NginxUploadLimit::class, ['site' => $site])
            ->set('limit', ' 64M ')
            ->call('save')
            ->assertSet('site.nginx_upload_limit', '64M')
            ->assertSee('Upload limit saved.');
    }

    public function test_empty_limit_resets_to_default(): void
    {
        $site = Site::factory()->create(['nginx_upload_limit' => '1G']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setNginxUploadLimit')
            ->with($site->username, '')
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(NginxUploadLimit::class, ['site' => $site])
            ->set('limit', '')
            ->call('save')
            ->assertSet('site.nginx_upload_limit', null)
            ->assertSee('Upload limit reset to the nginx default.');
    }

    public function test_invalid_limit_is_not_sent_to_daemon(): void
    {
        $site = Site::factory()->create(['nginx_upload_limit' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setNginxUploadLimit');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(NginxUploadLimit::class, ['site' => $site])
            ->set('limit', '64M; deny all;')
            ->call('save')
            ->assertSet('site.nginx_upload_limit', null)
            ->assertSee('Use a size');
    }

    public function test_daemon_failure_keeps_old_limit(): void
    {
        $site = Site::factory()->create(['nginx_upload_limit' => '1G']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setNginxUploadLimit')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(NginxUploadLimit::class, ['site' => $site])
            ->set('limit', '64M')
            ->call('save')
            ->assertSet('site.nginx_upload_limit', '1G')
            ->assertSee('Could not update upload limit.');
    }

    public function test_preset_fills_the_limit_field(): void
    {
        $site = Site::factory()->create(['nginx_upload_limit' => null]);

        Livewire::test(NginxUploadLimit::class, ['site' => $site])
            ->call('usePreset', '1g')
            ->assertSet('limit', '1G')
            ->call('usePreset', 'default')
            ->assertSet('limit', '');
    }
}
