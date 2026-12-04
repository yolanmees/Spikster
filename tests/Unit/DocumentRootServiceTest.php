<?php

namespace Tests\Unit;

use App\Models\AuditLog;
use App\Models\Site;
use App\Services\DaemonService;
use App\Services\DocumentRootService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DocumentRootServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_normalize_accepts_relative_and_nested_paths(): void
    {
        $this->assertSame('/public', DocumentRootService::normalize(' public '));
        $this->assertSame('/app/web/public', DocumentRootService::normalize('/app/web/public'));
        $this->assertSame('', DocumentRootService::normalize('/'));
        $this->assertSame('', DocumentRootService::normalize(null));
    }

    public function test_normalize_rejects_unsafe_paths(): void
    {
        $unsafe = [
            '../etc',
            '/app/../etc',
            '/foo//bar',
            '/foo; deny all;',
            '/foo bar',
            '/foo\\bar',
            str_repeat('/a', 200),
        ];

        foreach ($unsafe as $root) {
            try {
                DocumentRootService::normalize($root);
                $this->fail('Accepted unsafe path: '.$root);
            } catch (\InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_set_calls_daemon_stores_state_and_logs_the_change(): void
    {
        $site = Site::factory()->create(['basepath' => '/public']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setDocumentRoot')
            ->with($site->username, '/app/public')
            ->willReturn(true);

        $service = new DocumentRootService($daemon);

        $this->assertTrue($service->set($site, 'app/public'));
        $this->assertSame('/app/public', $site->fresh()->basepath);
        $this->assertTrue(AuditLog::where('description', 'Site document root updated')->exists());
    }

    public function test_empty_root_is_sent_as_an_empty_value(): void
    {
        $site = Site::factory()->create(['basepath' => '/public']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setDocumentRoot')
            ->with($site->username, '')
            ->willReturn(true);

        $service = new DocumentRootService($daemon);

        $this->assertTrue($service->set($site, '/'));
        $this->assertSame('', $site->fresh()->basepath);
    }

    public function test_same_root_does_not_call_daemon(): void
    {
        $site = Site::factory()->create(['basepath' => '/public']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setDocumentRoot');

        $service = new DocumentRootService($daemon);

        $this->assertTrue($service->set($site, 'public'));
        $this->assertSame('/public', $site->fresh()->basepath);
    }

    public function test_daemon_failure_keeps_old_state(): void
    {
        $site = Site::factory()->create(['basepath' => '/public']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setDocumentRoot')->willReturn(false);

        $service = new DocumentRootService($daemon);

        $this->assertFalse($service->set($site, '/app/public'));
        $this->assertSame('/public', $site->fresh()->basepath);
    }

    public function test_daemon_exception_keeps_old_state(): void
    {
        $site = Site::factory()->create(['basepath' => '/public']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setDocumentRoot')
            ->willThrowException(new \RuntimeException('daemon down'));

        $service = new DocumentRootService($daemon);

        $this->assertFalse($service->set($site, '/app/public'));
        $this->assertSame('/public', $site->fresh()->basepath);
    }

    public function test_panel_site_cannot_be_changed(): void
    {
        $site = Site::factory()->panel()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setDocumentRoot');

        $service = new DocumentRootService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->set($site, '/public');
    }
}
