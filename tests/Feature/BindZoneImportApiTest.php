<?php

namespace Tests\Feature;

use App\Models\DnsRecord;
use App\Models\Domain;
use App\Models\Site;
use App\Models\User;
use App\Services\DnsService;
use Tests\TestCase;

class BindZoneImportApiTest extends TestCase
{
    private function tokenHeaders(): array
    {
        $user = User::factory()->create();

        return ['Authorization' => 'Bearer '.$user->createToken('zone-import-test')->plainTextToken];
    }

    private function zoneText(): string
    {
        return implode("\n", [
            '$TTL 7200',
            '@ IN A 192.0.2.10',
            'www IN CNAME example.com.',
        ]);
    }

    private function mockParser(): DnsService
    {
        $dns = $this->createMock(DnsService::class);
        $dns->method('parseZoneFile')->willReturnCallback(
            fn (string $text): array => (new DnsService)->parseZoneFile($text)
        );
        $this->app->instance(DnsService::class, $dns);

        return $dns;
    }

    public function test_preview_returns_records_and_conflicts_without_writing(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();
        DnsRecord::create([
            'domain_id' => $domain->domain_id,
            'site_id' => $domain->site_id,
            'ttl' => 3600,
            'zone' => 'www',
            'type' => 'CNAME',
            'value' => 'example.com.',
        ]);

        $response = $this->withHeaders($this->tokenHeaders())
            ->postJson("/api/domains/{$domain->domain_id}/dns/import/preview", [
                'zone_text' => $this->zoneText(),
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('domain', $domain->domain)
            ->assertJsonPath('default_ttl', 7200)
            ->assertJsonCount(2, 'records')
            ->assertJsonCount(1, 'conflicts');

        $this->assertStringContainsString('CNAME www', $response->json('conflicts.0'));
        $this->assertSame(1, DnsRecord::where('domain_id', $domain->domain_id)->count());
    }

    public function test_preview_rejects_an_unsafe_zone(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();

        $this->withHeaders($this->tokenHeaders())
            ->postJson("/api/domains/{$domain->domain_id}/dns/import/preview", [
                'zone_text' => '$INCLUDE other.zone',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Line 1: INCLUDE directives cannot be imported.');
    }

    public function test_import_stores_records_and_applies_the_zone_ttl(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create([
            'default_ttl' => 3600,
        ]);
        $dns = $this->mockParser();
        $dns->expects($this->exactly(2))->method('addRecord');

        $response = $this->withHeaders($this->tokenHeaders())
            ->postJson("/api/domains/{$domain->domain_id}/dns/import", [
                'zone_text' => $this->zoneText(),
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('domain', $domain->domain)
            ->assertJsonPath('imported', 2)
            ->assertJsonPath('default_ttl', 7200)
            ->assertJsonPath('soa_updated', false);

        $records = DnsRecord::where('domain_id', $domain->domain_id)->get();
        $this->assertCount(2, $records);
        $this->assertSame(7200, $records->firstWhere('zone', 'www')->ttl);
        $this->assertSame(7200, $domain->fresh()->default_ttl);
    }

    public function test_import_applies_the_soa_from_the_zone_file(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();
        $dns = $this->mockParser();
        $dns->expects($this->once())->method('addRecord');

        $zone = implode("\n", [
            '$TTL 7200',
            '@ IN SOA ns1.example.com. hostmaster.example.com. ( 2026010101 3600 1800 604800 86400 )',
            '@ IN A 192.0.2.10',
        ]);

        $this->withHeaders($this->tokenHeaders())
            ->postJson("/api/domains/{$domain->domain_id}/dns/import", ['zone_text' => $zone])
            ->assertOk()
            ->assertJsonPath('imported', 1)
            ->assertJsonPath('soa_updated', true);

        $domain->refresh();
        $this->assertSame('ns1.example.com', $domain->soa_primary_ns);
        $this->assertSame('hostmaster.example.com', $domain->soa_hostmaster);
        $this->assertSame(1800, $domain->soa_retry);
    }

    public function test_import_refuses_a_conflicting_record_and_keeps_the_zone(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();
        DnsRecord::create([
            'domain_id' => $domain->domain_id,
            'site_id' => $domain->site_id,
            'ttl' => 3600,
            'zone' => 'www',
            'type' => 'CNAME',
            'value' => 'example.com.',
        ]);
        $this->mockParser();

        $response = $this->withHeaders($this->tokenHeaders())
            ->postJson("/api/domains/{$domain->domain_id}/dns/import", [
                'zone_text' => $this->zoneText(),
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertStringContainsString('conflicts', (string) $response->json('message'));
        $this->assertSame(1, DnsRecord::where('domain_id', $domain->domain_id)->count());
    }

    public function test_import_requires_authentication(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();

        $this->postJson("/api/domains/{$domain->domain_id}/dns/import", [
            'zone_text' => $this->zoneText(),
        ])->assertUnauthorized();
    }

    public function test_import_for_an_unknown_domain_returns_not_found(): void
    {
        $this->withHeaders($this->tokenHeaders())
            ->postJson('/api/domains/dom_missing/dns/import', [
                'zone_text' => $this->zoneText(),
            ])
            ->assertNotFound()
            ->assertJsonPath('success', false);
    }
}
