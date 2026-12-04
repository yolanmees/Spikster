<?php

namespace Tests\Unit;

use App\Models\Domain;
use App\Models\Server;
use App\Models\Site;
use App\Services\DaemonService;
use App\Services\SiteService;
use Tests\TestCase;

class SiteServiceIdnTest extends TestCase
{
    public function test_site_is_provisioned_with_a_punycode_domain(): void
    {
        $server = Server::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('createSite')
            ->with($this->callback(fn (array $params) => $params['domain'] === 'xn--mnchen-3ya.de'))
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        $site = (new SiteService)->createSite([
            'domain' => 'münchen.de',
            'server_id' => $server->id,
            'username' => 'idnuser',
            'password' => 'test-password',
            'database' => 'idndb',
            'php' => '8.4',
            'basepath' => '/public',
        ]);

        $this->assertSame('xn--mnchen-3ya.de', $site->domain);
        $this->assertSame('münchen.de', $site->display_domain);
        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, 'domain' => 'xn--mnchen-3ya.de']);
        $this->assertDatabaseHas('domains', ['domain' => 'xn--mnchen-3ya.de', 'site_id' => $site->site_id]);
        $this->assertInstanceOf(Site::class, $site);
        $this->assertInstanceOf(Domain::class, Domain::query()->where('domain', $site->domain)->firstOrFail());
    }
}
