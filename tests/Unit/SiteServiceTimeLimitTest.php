<?php

namespace Tests\Unit;

use App\Models\Server;
use App\Services\DaemonService;
use App\Services\SiteService;
use Tests\TestCase;

class SiteServiceTimeLimitTest extends TestCase
{
    protected function tearDown(): void
    {
        set_time_limit(0);

        parent::tearDown();
    }

    public function test_failed_site_creation_restores_the_php_time_limit(): void
    {
        set_time_limit(45);

        try {
            (new SiteService)->createSite([
                'domain' => 'missing-server.test',
                'server_id' => 'missing-server',
            ]);
            $this->fail('Expected the missing server to throw.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Server not found', $e->getMessage());
        }

        $this->assertSame('45', ini_get('max_execution_time'));
    }

    public function test_daemon_failure_restores_the_php_time_limit(): void
    {
        $server = Server::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('createSite')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        set_time_limit(45);

        try {
            (new SiteService)->createSite([
                'domain' => 'daemon-failure.test',
                'server_id' => $server->id,
            ]);
            $this->fail('Expected the daemon failure to throw.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Daemon failed', $e->getMessage());
        }

        $this->assertSame('45', ini_get('max_execution_time'));
    }
}
