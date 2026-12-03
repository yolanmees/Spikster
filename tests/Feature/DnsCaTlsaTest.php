<?php

namespace Tests\Feature;

use App\Models\Domain;
use App\Models\Site;
use App\Models\User;
use App\Services\DnsService;
use Tests\TestCase;

class DnsCaTlsaTest extends TestCase
{
    public function test_caa_record_can_be_created_from_panel(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();
        $value = '0 issue letsencrypt.org';

        $dnsService = $this->createMock(DnsService::class);
        $dnsService->expects($this->once())
            ->method('addRecord')
            ->with($domain->domain, '@', 'CAA', $value, 3600)
            ->willReturn('{"code":0}');
        $this->app->instance(DnsService::class, $dnsService);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.create', $domain->domain_id), [
                'zone' => '@',
                'type' => 'CAA',
                'value' => $value,
                'ttl' => 3600,
            ])
            ->assertRedirect(route('domain.show', $domain->domain_id));

        $this->assertDatabaseHas('dns_records', [
            'domain_id' => $domain->domain_id,
            'zone' => '@',
            'type' => 'CAA',
            'value' => $value,
        ]);
    }

    public function test_tlsa_record_can_be_created_from_panel(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();
        $value = '3 1 1 '.str_repeat('ab', 32);

        $dnsService = $this->createMock(DnsService::class);
        $dnsService->expects($this->once())
            ->method('addRecord')
            ->with($domain->domain, '_443._tcp', 'TLSA', $value, 3600)
            ->willReturn('{"code":0}');
        $this->app->instance(DnsService::class, $dnsService);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.create', $domain->domain_id), [
                'zone' => '_443._tcp',
                'type' => 'TLSA',
                'value' => $value,
                'ttl' => 3600,
            ])
            ->assertRedirect(route('domain.show', $domain->domain_id));

        $this->assertDatabaseHas('dns_records', [
            'domain_id' => $domain->domain_id,
            'zone' => '_443._tcp',
            'type' => 'TLSA',
            'value' => $value,
        ]);
    }
}
