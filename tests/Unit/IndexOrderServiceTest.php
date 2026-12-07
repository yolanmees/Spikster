<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\IndexOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IndexOrderServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_normalize_trims_and_keeps_a_valid_order(): void
    {
        $this->assertSame('index.php index.html', IndexOrderService::normalize('  index.php   index.html  '));
        $this->assertNull(IndexOrderService::normalize('   '));
        $this->assertNull(IndexOrderService::normalize(null));
    }

    public function test_normalize_rejects_unsafe_or_duplicate_files(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        IndexOrderService::normalize('../index.php');
    }

    public function test_normalize_rejects_too_many_files(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        IndexOrderService::normalize('a.html b.html c.html d.html e.html f.html');
    }

    public function test_normalize_rejects_duplicate_files(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        IndexOrderService::normalize('index.php INDEX.php');
    }

    public function test_saving_an_order_calls_daemon_and_stores_state(): void
    {
        $site = Site::factory()->create(['index_order' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setIndexOrder')
            ->with($site->username, 'index.php index.html')
            ->willReturn(true);

        $service = new IndexOrderService($daemon);

        $this->assertTrue($service->set($site, 'index.php index.html'));
        $this->assertSame('index.php index.html', $site->fresh()->index_order);
    }

    public function test_clearing_an_order_sends_an_empty_value(): void
    {
        $site = Site::factory()->create(['index_order' => 'index.php index.html']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setIndexOrder')
            ->with($site->username, '')
            ->willReturn(true);

        $service = new IndexOrderService($daemon);

        $this->assertTrue($service->set($site, ''));
        $this->assertNull($site->fresh()->index_order);
    }

    public function test_daemon_failure_keeps_old_state(): void
    {
        $site = Site::factory()->create(['index_order' => 'index.html index.php']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setIndexOrder')->willReturn(false);

        $service = new IndexOrderService($daemon);

        $this->assertFalse($service->set($site, 'index.php'));
        $this->assertSame('index.html index.php', $site->fresh()->index_order);
    }

    public function test_daemon_exception_keeps_old_state(): void
    {
        $site = Site::factory()->create(['index_order' => 'index.html']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setIndexOrder')
            ->willThrowException(new \RuntimeException('daemon down'));

        $service = new IndexOrderService($daemon);

        $this->assertFalse($service->set($site, 'index.php'));
        $this->assertSame('index.html', $site->fresh()->index_order);
    }

    public function test_panel_site_cannot_be_changed(): void
    {
        $site = Site::factory()->create(['panel' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setIndexOrder');

        $service = new IndexOrderService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->set($site, 'index.php');
    }
}
