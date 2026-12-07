<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\DocumentRoot;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DocumentRootTest extends TestCase
{
    use RefreshDatabase;

    public function test_save_stores_the_document_root(): void
    {
        $site = Site::factory()->create(['basepath' => '/public']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setDocumentRoot')
            ->with($site->username, '/app/public')
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(DocumentRoot::class, ['site' => $site])
            ->set('root', 'app/public')
            ->call('save')
            ->assertSet('site.basepath', '/app/public')
            ->assertSee('Document root saved.');
    }

    public function test_empty_root_sets_the_site_home(): void
    {
        $site = Site::factory()->create(['basepath' => '/public']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setDocumentRoot')
            ->with($site->username, '')
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(DocumentRoot::class, ['site' => $site])
            ->set('root', '/')
            ->call('save')
            ->assertSet('site.basepath', '')
            ->assertSee('Document root set to the site home.');
    }

    public function test_invalid_root_is_not_sent_to_daemon(): void
    {
        $site = Site::factory()->create(['basepath' => '/public']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setDocumentRoot');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(DocumentRoot::class, ['site' => $site])
            ->set('root', '../etc')
            ->call('save')
            ->assertSet('site.basepath', '/public')
            ->assertSee('Use a path inside the site folder');
    }

    public function test_daemon_failure_keeps_the_old_root(): void
    {
        $site = Site::factory()->create(['basepath' => '/public']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setDocumentRoot')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(DocumentRoot::class, ['site' => $site])
            ->set('root', '/app/public')
            ->call('save')
            ->assertSet('site.basepath', '/public')
            ->assertSee('Could not update document root.');
    }

    public function test_preset_fills_the_root_field(): void
    {
        $site = Site::factory()->create(['basepath' => '/public']);

        Livewire::test(DocumentRoot::class, ['site' => $site])
            ->call('usePreset', 'site')
            ->assertSet('root', '')
            ->call('usePreset', 'public')
            ->assertSet('root', '/public')
            ->call('usePreset', 'web')
            ->assertSet('root', '/web');
    }

    public function test_component_shows_the_current_root(): void
    {
        $site = Site::factory()->create(['basepath' => '/app/public']);

        Livewire::test(DocumentRoot::class, ['site' => $site])
            ->assertSee('/home/'.$site->username.'/web/app/public');
    }
}
