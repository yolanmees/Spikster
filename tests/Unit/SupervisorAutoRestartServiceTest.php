<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\SupervisorAutoRestartService;
use Tests\TestCase;

class SupervisorAutoRestartServiceTest extends TestCase
{
    public function test_set_sends_the_validated_command_and_saves_the_flag(): void
    {
        $site = Site::factory()->create([
            'username' => 'webuser',
            'supervisor' => 'node app.js',
            'supervisor_auto_restart' => true,
        ]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setSupervisorAutoRestart')
            ->with('webuser', 'node app.js', false)
            ->willReturn(['success' => true]);
        $this->app->instance(DaemonService::class, $daemon);

        $result = (new SupervisorAutoRestartService($daemon))->set($site, false);

        $this->assertSame(['success' => true, 'message' => 'Auto restart disabled.'], $result);
        $this->assertFalse($site->fresh()->supervisor_auto_restart);
    }

    public function test_set_rejects_an_unsafe_command(): void
    {
        $site = Site::factory()->create(['supervisor' => 'node app.js; id']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setSupervisorAutoRestart');

        $result = (new SupervisorAutoRestartService($daemon))->set($site, false);

        $this->assertSame(['success' => false, 'message' => 'Invalid supervisor command.'], $result);
    }

    public function test_set_reports_a_daemon_failure(): void
    {
        $site = Site::factory()->create(['supervisor' => 'node app.js', 'supervisor_auto_restart' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setSupervisorAutoRestart')->willReturn(['success' => false]);

        $result = (new SupervisorAutoRestartService($daemon))->set($site, false);

        $this->assertFalse($result['success']);
        $this->assertTrue($site->fresh()->supervisor_auto_restart);
    }
}
