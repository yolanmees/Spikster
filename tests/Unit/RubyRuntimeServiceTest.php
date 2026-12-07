<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\RubyRuntimeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RubyRuntimeServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_start_sends_script_and_port_to_the_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runRubyApp')
            ->with($site->username, 'start', 'config.ru', 9200)
            ->willReturn(['success' => true, 'output' => 'started']);

        $result = (new RubyRuntimeService($daemon))->run($site, 'start', 'config.ru', 9200);

        $this->assertTrue($result['success']);
        $this->assertSame('started', $result['output']);
        $this->assertSame('config.ru', $site->fresh()->ruby_script);
        $this->assertSame(9200, $site->fresh()->ruby_port);
        $this->assertTrue($site->fresh()->ruby_status);
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => Site::class,
            'auditable_id' => $site->id,
            'description' => 'Ruby app started for '.$site->domain,
        ]);
    }

    public function test_stop_keeps_saved_script_and_port(): void
    {
        $site = Site::factory()->create([
            'ruby_script' => 'server.rb',
            'ruby_port' => 9300,
            'ruby_status' => true,
        ]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('runRubyApp')
            ->with($site->username, 'stop', 'server.rb', 9300)
            ->willReturn(['success' => true, 'output' => 'stopped']);

        $result = (new RubyRuntimeService($daemon))->run($site, 'stop');

        $this->assertTrue($result['success']);
        $fresh = $site->fresh();
        $this->assertSame('server.rb', $fresh->ruby_script);
        $this->assertSame(9300, $fresh->ruby_port);
        $this->assertFalse($fresh->ruby_status);
    }

    public function test_invalid_action_is_rejected_before_the_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runRubyApp');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid Ruby action');

        (new RubyRuntimeService($daemon))->run($site, 'start; id', 'config.ru', 9292);
    }

    public function test_unsafe_script_is_rejected_before_the_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runRubyApp');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid Ruby script name');

        (new RubyRuntimeService($daemon))->run($site, 'start', "config.ru'; id; #", 9292);
    }

    public function test_script_path_is_rejected_before_the_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runRubyApp');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid Ruby script name');

        (new RubyRuntimeService($daemon))->run($site, 'start', '../config.ru', 9292);
    }

    public function test_invalid_port_is_rejected_before_the_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runRubyApp');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid Ruby port');

        (new RubyRuntimeService($daemon))->run($site, 'start', 'config.ru', 80);
    }

    public function test_panel_site_is_rejected_before_the_daemon_call(): void
    {
        $site = Site::factory()->panel()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('runRubyApp');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Cannot run a Ruby app for the panel site');

        (new RubyRuntimeService($daemon))->run($site, 'start', 'config.ru', 9292);
    }

    public function test_failed_daemon_result_keeps_the_old_state(): void
    {
        $site = Site::factory()->create(['ruby_status' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('runRubyApp')->willReturn(['success' => false, 'output' => 'puma: not found']);

        $result = (new RubyRuntimeService($daemon))->run($site, 'start', 'config.ru', 9292);

        $this->assertFalse($result['success']);
        $this->assertSame('puma: not found', $result['output']);
        $this->assertFalse($site->fresh()->ruby_status);
        $this->assertDatabaseMissing('audit_logs', [
            'auditable_type' => Site::class,
            'auditable_id' => $site->id,
        ]);
    }

    public function test_daemon_exception_returns_a_failure_message(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('runRubyApp')->willThrowException(new \RuntimeException('socket gone'));

        $result = (new RubyRuntimeService($daemon))->run($site, 'start', 'config.ru', 9292);

        $this->assertFalse($result['success']);
        $this->assertSame('Cannot reach the daemon.', $result['output']);
    }
}
