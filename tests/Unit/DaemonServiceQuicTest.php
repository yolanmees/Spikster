<?php

namespace Tests\Unit;

use App\Services\DaemonService;
use Tests\TestCase;

class DaemonServiceQuicTest extends TestCase
{
    public function test_quic_support_reads_daemon_response(): void
    {
        $daemon = $this->getMockBuilder(DaemonService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['send'])
            ->getMock();
        $daemon->expects($this->once())
            ->method('send')
            ->with('nginx.quic-support')
            ->willReturn(['supported' => true]);

        $this->assertTrue($daemon->nginxSupportsQuic());
    }

    public function test_quic_support_fails_closed_when_daemon_throws(): void
    {
        $daemon = $this->getMockBuilder(DaemonService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['send'])
            ->getMock();
        $daemon->method('send')
            ->willThrowException(new \RuntimeException('daemon down'));

        $this->assertFalse($daemon->nginxSupportsQuic());
    }

    public function test_quic_support_fails_closed_on_empty_response(): void
    {
        $daemon = $this->getMockBuilder(DaemonService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['send'])
            ->getMock();
        $daemon->method('send')->willReturn([]);

        $this->assertFalse($daemon->nginxSupportsQuic());
    }
}
