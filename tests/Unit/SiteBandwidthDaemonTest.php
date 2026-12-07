<?php

namespace Tests\Unit;

use App\Services\DaemonService;
use Tests\TestCase;

class SiteBandwidthDaemonTest extends TestCase
{
    public function test_site_bandwidth_decodes_daemon_output(): void
    {
        $daemon = $this->getMockBuilder(DaemonService::class)
            ->onlyMethods(['send'])
            ->getMock();
        $daemon->expects($this->once())
            ->method('send')
            ->with('site.bandwidth', ['username' => 'webuser', 'days' => '7'])
            ->willReturn([
                'success' => true,
                'output' => json_encode([
                    'bytes_sent' => 2048,
                    'requests' => 4,
                    'days' => 7,
                    'available' => true,
                ]),
            ]);

        $this->assertSame([
            'bytes_sent' => 2048,
            'requests' => 4,
            'days' => 7,
            'available' => true,
        ], $daemon->siteBandwidth('webuser', 7));
    }

    public function test_site_bandwidth_rejects_bad_username(): void
    {
        $daemon = $this->getMockBuilder(DaemonService::class)
            ->onlyMethods(['send'])
            ->getMock();
        $daemon->expects($this->never())->method('send');

        $this->expectException(\InvalidArgumentException::class);

        $daemon->siteBandwidth('bad;user');
    }

    public function test_site_bandwidth_rejects_bad_period(): void
    {
        $daemon = $this->getMockBuilder(DaemonService::class)
            ->onlyMethods(['send'])
            ->getMock();
        $daemon->expects($this->never())->method('send');

        $this->expectException(\InvalidArgumentException::class);

        $daemon->siteBandwidth('webuser', 200);
    }

    public function test_site_bandwidth_rejects_invalid_daemon_output(): void
    {
        $daemon = $this->getMockBuilder(DaemonService::class)
            ->onlyMethods(['send'])
            ->getMock();
        $daemon->method('send')->willReturn(['success' => true, 'output' => 'not json']);

        $this->expectException(\RuntimeException::class);

        $daemon->siteBandwidth('webuser');
    }
}
