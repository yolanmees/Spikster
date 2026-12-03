<?php

namespace Tests\Feature;

use App\Models\DnsRecord;
use App\Models\Domain;
use App\Models\Site;
use App\Models\User;
use Tests\TestCase;

class BindZoneExportApiTest extends TestCase
{
    private function tokenHeaders(): array
    {
        $user = User::factory()->create();

        return ['Authorization' => 'Bearer '.$user->createToken('zone-export-test')->plainTextToken];
    }

    public function test_export_returns_bind_zone_as_json(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create([
            'domain' => 'example.com',
            'default_ttl' => 7200,
            'soa_primary_ns' => 'ns1.example.com.',
            'soa_hostmaster' => 'hostmaster@example.com',
        ]);

        DnsRecord::create([
            'domain_id' => $domain->domain_id,
            'site_id' => $domain->site_id,
            'ttl' => 1800,
            'zone' => 'www',
            'type' => 'CNAME',
            'value' => 'example.com.',
        ]);

        $response = $this->withHeaders($this->tokenHeaders())
            ->getJson("/api/domains/{$domain->domain_id}/dns/export");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('domain', 'example.com')
            ->assertJsonPath('filename', 'example.com.zone');

        $zone = (string) $response->json('zone');
        $this->assertStringContainsString('$TTL 7200', $zone);
        $this->assertStringContainsString('ns1.example.com. hostmaster.example.com.', $zone);
        $this->assertStringContainsString('CNAME  example.com.', $zone);
    }

    public function test_export_matches_the_panel_download(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create([
            'domain' => 'example.test',
        ]);

        $apiZone = $this->withHeaders($this->tokenHeaders())
            ->getJson("/api/domains/{$domain->domain_id}/dns/export")
            ->json('zone');

        $panelZone = $this->actingAs(User::factory()->create())
            ->get(route('domain.dns.export', $domain->domain_id))
            ->getContent();

        $this->assertSame($panelZone, $apiZone);
    }

    public function test_export_needs_authentication(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();

        $this->getJson("/api/domains/{$domain->domain_id}/dns/export")
            ->assertUnauthorized();
    }

    public function test_export_for_an_unknown_domain_returns_not_found(): void
    {
        $this->withHeaders($this->tokenHeaders())
            ->getJson('/api/domains/dom_missing/dns/export')
            ->assertNotFound()
            ->assertJsonPath('success', false);
    }
}
