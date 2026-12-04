<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\ComposerService;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ComposerServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_install_is_sent_to_the_daemon_and_audited(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runComposer')
            ->with($site->username, 'install')
            ->willReturn(['success' => true, 'output' => "Installing dependencies\n"]);

        $service = new ComposerService($daemon);
        $result = $service->run($site, 'install');

        $this->assertTrue($result['success']);
        $this->assertSame('Installing dependencies', $result['output']);
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => Site::class,
            'auditable_id' => $site->id,
            'description' => 'Composer install run for '.$site->domain,
        ]);
    }

    public function test_update_is_allowed(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runComposer')
            ->with($site->username, 'update')
            ->willReturn(['success' => true, 'output' => 'Updated']);

        $result = (new ComposerService($daemon))->run($site, 'update');

        $this->assertTrue($result['success']);
    }

    public function test_invalid_action_is_rejected_before_the_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runComposer');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid Composer action');

        (new ComposerService($daemon))->run($site, 'install; rm -rf /');
    }

    public function test_panel_site_is_rejected_before_the_daemon_call(): void
    {
        $site = Site::factory()->panel()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runComposer');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Cannot run Composer for the panel site');

        (new ComposerService($daemon))->run($site, 'install');
    }

    public function test_failed_daemon_result_has_no_audit_line(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('runComposer')->willReturn(['success' => false, 'output' => 'composer: not found']);

        $result = (new ComposerService($daemon))->run($site, 'install');

        $this->assertFalse($result['success']);
        $this->assertSame('composer: not found', $result['output']);
        $this->assertDatabaseMissing('audit_logs', [
            'auditable_type' => Site::class,
            'auditable_id' => $site->id,
        ]);
    }

    public function test_daemon_exception_returns_a_failure_message(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('runComposer')->willThrowException(new \RuntimeException('socket gone'));

        $result = (new ComposerService($daemon))->run($site, 'install');

        $this->assertFalse($result['success']);
        $this->assertSame('Cannot reach the daemon.', $result['output']);
    }
}
