<?php

namespace Tests\Unit;

use App\Services\DaemonService;
use Tests\TestCase;

class PanelDomainRestrictDaemonTest extends TestCase
{
    public function test_apply_sends_command(): void
    {
        $daemon = $this->getMockBuilder(DaemonService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['send'])
            ->getMock();
        $daemon->expects($this->once())
            ->method('send')
            ->with('panel_domain_restrict', ['domain' => 'panel.example.com'])
            ->willReturn(['ok' => true]);

        $this->assertTrue($daemon->applyPanelDomainRestrict('panel.example.com'));
    }

    public function test_apply_fails_closed_when_daemon_throws(): void
    {
        $daemon = $this->getMockBuilder(DaemonService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['send'])
            ->getMock();
        $daemon->method('send')
            ->willThrowException(new \RuntimeException('daemon down'));

        $this->assertFalse($daemon->applyPanelDomainRestrict('panel.example.com'));
    }
}
