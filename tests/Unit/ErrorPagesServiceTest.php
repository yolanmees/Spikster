<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\ErrorPagesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ErrorPagesServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_saving_pages_calls_daemon_and_sorts_by_status(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setErrorPages')
            ->with($site->username, [
                404 => '<h1>Missing</h1>',
                503 => '<h1>Back soon</h1>',
            ])
            ->willReturn(true);

        $service = new ErrorPagesService($daemon);
        $pages = [503 => '<h1>Back soon</h1>', 404 => '<h1>Missing</h1>'];

        $this->assertTrue($service->save($site, $pages));
        $this->assertSame([404 => '<h1>Missing</h1>', 503 => '<h1>Back soon</h1>'], $site->fresh()->error_pages);
    }

    public function test_empty_value_removes_a_page(): void
    {
        $site = Site::factory()->create([
            'error_pages' => [404 => 'missing', 500 => 'broken'],
        ]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setErrorPages')
            ->with($site->username, [404 => 'missing'])
            ->willReturn(true);

        $service = new ErrorPagesService($daemon);

        $this->assertTrue($service->save($site, [404 => 'missing', 500 => '', 503 => '']));
        $this->assertSame([404 => 'missing'], $site->fresh()->error_pages);
    }

    public function test_daemon_failure_keeps_old_pages(): void
    {
        $site = Site::factory()->create(['error_pages' => [404 => 'old']]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setErrorPages')->willReturn(false);

        $service = new ErrorPagesService($daemon);

        $this->assertFalse($service->save($site, [404 => 'new']));
        $this->assertSame([404 => 'old'], $site->fresh()->error_pages);
    }

    public function test_daemon_exception_keeps_old_pages(): void
    {
        $site = Site::factory()->create(['error_pages' => [404 => 'old']]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setErrorPages')
            ->willThrowException(new \RuntimeException('daemon down'));

        $service = new ErrorPagesService($daemon);

        $this->assertFalse($service->save($site, [404 => 'new']));
        $this->assertSame([404 => 'old'], $site->fresh()->error_pages);
    }

    public function test_unsupported_status_is_rejected_before_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setErrorPages');

        $service = new ErrorPagesService($daemon);

        $this->expectException(\InvalidArgumentException::class);
        $service->save($site, [403 => 'forbidden']);
    }

    public function test_oversized_page_is_rejected_before_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setErrorPages');

        $service = new ErrorPagesService($daemon);

        $this->expectException(\InvalidArgumentException::class);
        $service->save($site, [404 => str_repeat('x', ErrorPagesService::MAX_BYTES + 1)]);
    }

    public function test_non_string_page_is_rejected_before_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setErrorPages');

        $service = new ErrorPagesService($daemon);

        $this->expectException(\InvalidArgumentException::class);
        $service->save($site, [404 => ['not text']]);
    }

    public function test_panel_site_cannot_be_changed(): void
    {
        $site = Site::factory()->panel()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setErrorPages');

        $service = new ErrorPagesService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->save($site, [404 => 'missing']);
    }

    public function test_pages_ignores_invalid_stored_data(): void
    {
        $site = Site::factory()->create(['error_pages' => [403 => 'old', 404 => 'missing']]);

        $this->assertSame([404 => 'missing'], ErrorPagesService::pages($site));
    }
}
