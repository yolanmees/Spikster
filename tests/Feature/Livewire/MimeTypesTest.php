<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\MimeTypes;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MimeTypesTest extends TestCase
{
    use RefreshDatabase;

    public function test_add_and_save_stores_the_mime_type(): void
    {
        $site = Site::factory()->create(['mime_types' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setMimeTypes')
            ->with($site->username, [['extension' => 'wasm', 'type' => 'application/wasm']])
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(MimeTypes::class, ['site' => $site])
            ->set('newExtension', ' wasm ')
            ->set('newType', ' application/wasm ')
            ->call('addType')
            ->assertSee('MIME type added.')
            ->call('save')
            ->assertSet('site.mime_types', [['extension' => 'wasm', 'type' => 'application/wasm']])
            ->assertSee('MIME types saved.');
    }

    public function test_remove_and_save_clears_the_mime_type(): void
    {
        $site = Site::factory()->create(['mime_types' => [['extension' => 'wasm', 'type' => 'application/wasm']]]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setMimeTypes')
            ->with($site->username, [])
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(MimeTypes::class, ['site' => $site])
            ->call('removeType', 0)
            ->call('save')
            ->assertSet('site.mime_types', [])
            ->assertSee('MIME types saved.');
    }

    public function test_invalid_mime_type_is_not_sent_to_daemon(): void
    {
        $site = Site::factory()->create(['mime_types' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setMimeTypes');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(MimeTypes::class, ['site' => $site])
            ->set('newExtension', 'wasm')
            ->set('newType', 'application/wasm; deny all')
            ->call('addType')
            ->assertSee('Invalid MIME type');
    }

    public function test_duplicate_extension_is_rejected(): void
    {
        $site = Site::factory()->create(['mime_types' => [['extension' => 'wasm', 'type' => 'application/wasm']]]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setMimeTypes');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(MimeTypes::class, ['site' => $site])
            ->set('newExtension', 'WASM')
            ->set('newType', 'text/plain')
            ->call('addType')
            ->assertSee('already exists');
    }

    public function test_daemon_failure_keeps_old_mime_types(): void
    {
        $site = Site::factory()->create(['mime_types' => [['extension' => 'wasm', 'type' => 'application/wasm']]]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setMimeTypes')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(MimeTypes::class, ['site' => $site])
            ->set('newExtension', 'avif')
            ->set('newType', 'image/avif')
            ->call('addType')
            ->call('save')
            ->assertSet('site.mime_types', [['extension' => 'wasm', 'type' => 'application/wasm']])
            ->assertSee('Could not save MIME types.');
    }
}
