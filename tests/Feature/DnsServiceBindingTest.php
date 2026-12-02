<?php

namespace Tests\Feature;

use App\Models\Domain;
use App\Models\Site;
use App\Models\User;
use App\Services\DnsService;
use Tests\TestCase;

class DnsServiceBindingTest extends TestCase
{
    public function test_https_record_can_be_created_from_panel(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();
        $value = '1 . alpn="h2,h3"';

        $dnsService = $this->createMock(DnsService::class);
        $dnsService->expects($this->once())
            ->method('addRecord')
            ->with($domain->domain, '@', 'HTTPS', $value, 3600)
            ->willReturn('{"code":0}');
        $this->app->instance(DnsService::class, $dnsService);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.create', $domain->domain_id), [
                'zone' => '@',
                'type' => 'HTTPS',
                'value' => $value,
                'ttl' => 3600,
            ])
            ->assertRedirect(route('domain.show', $domain->domain_id));

        $this->assertDatabaseHas('dns_records', [
            'domain_id' => $domain->domain_id,
            'zone' => '@',
            'type' => 'HTTPS',
            'value' => $value,
        ]);
    }

    public function test_svcb_record_can_be_created_from_panel(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();
        $value = '0 app.example.com. port=8443';

        $dnsService = $this->createMock(DnsService::class);
        $dnsService->expects($this->once())
            ->method('addRecord')
            ->with($domain->domain, 'app', 'SVCB', $value, 3600)
            ->willReturn('{"code":0}');
        $this->app->instance(DnsService::class, $dnsService);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.create', $domain->domain_id), [
                'zone' => 'app',
                'type' => 'SVCB',
                'value' => $value,
                'ttl' => 3600,
            ])
            ->assertRedirect(route('domain.show', $domain->domain_id));

        $this->assertDatabaseHas('dns_records', [
            'domain_id' => $domain->domain_id,
            'zone' => 'app',
            'type' => 'SVCB',
            'value' => $value,
        ]);
    }
}
