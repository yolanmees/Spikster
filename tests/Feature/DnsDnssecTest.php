<?php

namespace Tests\Feature;

use App\Models\Domain;
use App\Models\Site;
use App\Models\User;
use App\Services\DnsService;
use Tests\TestCase;

class DnsDnssecTest extends TestCase
{
    public function test_enable_dnssec_signs_the_zone_and_shows_the_ds_records(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();

        $dnsService = $this->createMock(DnsService::class);
        $dnsService->expects($this->once())
            ->method('enableDnssec')
            ->with($domain->domain)
            ->willReturn('{"code":0,"message":"DNSSEC enabled."}');
        $dnsService->method('getDsRecords')
            ->with($domain->domain)
            ->willReturn([$this->dsRecord()]);
        $this->app->instance(DnsService::class, $dnsService);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dnssec.enable', $domain->domain_id))
            ->assertRedirect(route('domain.show', $domain->domain_id))
            ->assertSessionHas('success');

        $this->get(route('domain.show', $domain->domain_id))
            ->assertOk()
            ->assertSee('DNSSEC')
            ->assertSee('Signed')
            ->assertSee('12345')
            ->assertSee('ABCDEF');
    }

    public function test_enable_button_is_shown_for_an_unsigned_zone(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();

        $dnsService = $this->createMock(DnsService::class);
        $dnsService->method('getDsRecords')->willReturn([]);
        $this->app->instance(DnsService::class, $dnsService);

        $this->actingAs(User::factory()->create())
            ->get(route('domain.show', $domain->domain_id))
            ->assertOk()
            ->assertSee('Enable DNSSEC')
            ->assertDontSee('Signed');
    }

    public function test_service_error_is_reported_to_the_user(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();

        $dnsService = $this->createMock(DnsService::class);
        $dnsService->expects($this->once())
            ->method('enableDnssec')
            ->willReturn('{"code":1,"message":"Zone signing failed."}');
        $this->app->instance(DnsService::class, $dnsService);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dnssec.enable', $domain->domain_id))
            ->assertRedirect(route('domain.show', $domain->domain_id))
            ->assertSessionHas('error', 'Zone signing failed.');
    }

    public function test_service_exception_is_reported_to_the_user(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();

        $dnsService = $this->createMock(DnsService::class);
        $dnsService->expects($this->once())
            ->method('enableDnssec')
            ->willThrowException(new \Exception('dnssec-keygen failed'));
        $this->app->instance(DnsService::class, $dnsService);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dnssec.enable', $domain->domain_id))
            ->assertRedirect(route('domain.show', $domain->domain_id))
            ->assertSessionHas('error', 'Failed to enable DNSSEC: dnssec-keygen failed');
    }

    public function test_enable_dnssec_on_unknown_domain_returns_not_found(): void
    {
        $dnsService = $this->createMock(DnsService::class);
        $dnsService->expects($this->never())->method('enableDnssec');
        $this->app->instance(DnsService::class, $dnsService);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dnssec.enable', 'missing-domain-id'))
            ->assertNotFound();
    }

    private function dsRecord(): array
    {
        return [
            'key_tag' => '12345',
            'algorithm' => '8',
            'digest_type' => '2',
            'digest' => 'ABCDEF',
            'record' => 'example.com. IN DS 12345 8 2 ABCDEF',
        ];
    }
}
