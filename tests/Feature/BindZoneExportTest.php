<?php

namespace Tests\Feature;

use App\Models\DnsRecord;
use App\Models\Domain;
use App\Models\Site;
use App\Models\User;
use Tests\TestCase;

class BindZoneExportTest extends TestCase
{
    public function test_export_downloads_a_bind_zone_file(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create([
            'domain' => 'example.com',
            'default_ttl' => 7200,
            'soa_primary_ns' => 'ns1.example.com.',
            'soa_hostmaster' => 'hostmaster@example.com',
            'soa_refresh' => 3600,
            'soa_retry' => 1800,
            'soa_expire' => 604800,
            'soa_minimum' => 86400,
        ]);

        DnsRecord::create([
            'domain_id' => $domain->domain_id,
            'site_id' => $domain->site_id,
            'ttl' => 1800,
            'zone' => 'www',
            'type' => 'CNAME',
            'value' => 'example.com.',
        ]);

        $response = $this->actingAs(User::factory()->create())
            ->get(route('domain.dns.export', $domain->domain_id));

        $response->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=utf-8');

        $this->assertStringContainsString(
            'attachment; filename="example.com.zone"',
            (string) $response->headers->get('Content-Disposition')
        );
        $this->assertStringContainsString('$TTL 7200', (string) $response->getContent());
        $this->assertStringContainsString('ns1.example.com. hostmaster.example.com.', (string) $response->getContent());
        $this->assertStringContainsString('CNAME  example.com.', (string) $response->getContent());
    }

    public function test_domain_page_offers_the_export_button(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();

        $this->actingAs(User::factory()->create())
            ->get(route('domain.show', $domain->domain_id))
            ->assertOk()
            ->assertSee(route('domain.dns.export', $domain->domain_id))
            ->assertSee('Export BIND Zone');
    }

    public function test_export_for_an_unknown_domain_returns_not_found(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('domain.dns.export', 'dom_missing'))
            ->assertNotFound();
    }
}
