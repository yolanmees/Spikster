<?php

namespace Tests\Unit;

use App\Models\Server;
use App\Models\Site;
use App\Services\PrPreviewService;
use App\Services\RemoteDaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrPreviewServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_url_uses_a_port_per_pull_request(): void
    {
        $site = Site::factory()->forServer(Server::factory()->create(['ip' => '203.0.113.10']))->create();

        $this->assertSame('http://203.0.113.10:8242/', PrPreviewService::urlFor($site, 42));
        $this->assertSame('http://203.0.113.10:8201/', PrPreviewService::urlFor($site, 1));
    }

    public function test_url_wraps_ipv6_and_rejects_bad_numbers(): void
    {
        $site = Site::factory()->forServer(Server::factory()->create(['ip' => '2001:db8::1']))->create();

        $this->assertSame('http://[2001:db8::1]:8242/', PrPreviewService::urlFor($site, 42));
        $this->assertNull(PrPreviewService::urlFor($site, 0));
        $this->assertNull(PrPreviewService::urlFor($site, 100));
    }

    public function test_url_is_null_without_a_valid_server_ip(): void
    {
        $site = Site::factory()->forServer(Server::factory()->create(['ip' => 'not-an-ip']))->create();

        $this->assertNull(PrPreviewService::urlFor($site, 42));
    }

    public function test_create_skips_the_daemon_for_a_bad_branch(): void
    {
        $site = Site::factory()->withRepository()->create(['username' => 'webuser']);

        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->never())->method('send');

        try {
            (new PrPreviewService($daemon))->create($site, 42, 'main; id');
            $this->fail('Expected an invalid branch to be rejected');
        } catch (\InvalidArgumentException) {
            $this->assertTrue(true);
        }
    }

    public function test_remove_reports_a_daemon_failure(): void
    {
        $site = Site::factory()->withRepository()->create(['username' => 'webuser']);

        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')->willReturn([
            'success' => false,
            'error' => 'cannot remove preview',
        ]);

        $result = (new PrPreviewService($daemon))->remove($site, 42);

        $this->assertFalse($result['success']);
        $this->assertSame('cannot remove preview', $result['message']);
    }
}
