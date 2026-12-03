<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\IndexOrder;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class IndexOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_save_stores_the_index_order(): void
    {
        $site = Site::factory()->create(['index_order' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setIndexOrder')
            ->with($site->username, 'index.php index.html')
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(IndexOrder::class, ['site' => $site])
            ->set('order', '  index.php index.html  ')
            ->call('save')
            ->assertSet('site.index_order', 'index.php index.html')
            ->assertSee('Index order saved.');
    }

    public function test_empty_order_resets_to_default(): void
    {
        $site = Site::factory()->create(['index_order' => 'index.php index.html']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setIndexOrder')
            ->with($site->username, '')
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(IndexOrder::class, ['site' => $site])
            ->set('order', '')
            ->call('save')
            ->assertSet('site.index_order', null)
            ->assertSee('Index order reset to the nginx default.');
    }

    public function test_invalid_order_is_not_sent_to_daemon(): void
    {
        $site = Site::factory()->create(['index_order' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setIndexOrder');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(IndexOrder::class, ['site' => $site])
            ->set('order', 'index.php; deny all;')
            ->call('save')
            ->assertSet('site.index_order', null)
            ->assertSee('Invalid index file');
    }

    public function test_daemon_failure_keeps_old_order(): void
    {
        $site = Site::factory()->create(['index_order' => 'index.html index.php']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setIndexOrder')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(IndexOrder::class, ['site' => $site])
            ->set('order', 'index.php')
            ->call('save')
            ->assertSet('site.index_order', 'index.html index.php')
            ->assertSee('Could not update index order.');
    }

    public function test_preset_fills_the_order_field(): void
    {
        $site = Site::factory()->create(['index_order' => null]);

        Livewire::test(IndexOrder::class, ['site' => $site])
            ->call('usePreset', 'php')
            ->assertSet('order', 'index.php index.html index.htm')
            ->call('usePreset', 'default')
            ->assertSet('order', '');
    }
}
