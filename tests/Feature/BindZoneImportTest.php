<?php

namespace Tests\Feature;

use App\Models\DnsRecord;
use App\Models\Domain;
use App\Models\Site;
use App\Models\User;
use App\Services\DnsService;
use Tests\TestCase;

class BindZoneImportTest extends TestCase
{
    private function zoneText(): string
    {
        return implode("\n", [
            '$TTL 7200',
            '@ IN A 192.0.2.10',
            'www IN CNAME example.com.',
        ]);
    }

    private function record(Domain $domain, string $zone, string $type, string $value): DnsRecord
    {
        return DnsRecord::create([
            'domain_id' => $domain->domain_id,
            'site_id' => $domain->site_id,
            'ttl' => 3600,
            'zone' => $zone,
            'type' => $type,
            'value' => $value,
        ]);
    }

    public function test_import_form_is_available(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();

        $this->actingAs(User::factory()->create())
            ->get(route('domain.dns.import', $domain->domain_id))
            ->assertOk()
            ->assertSee('Import BIND Zone')
            ->assertSee('Zone file contents');
    }

    public function test_preview_shows_records_without_writing_them(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.import.preview', $domain->domain_id), [
                'zone_text' => $this->zoneText(),
            ])
            ->assertRedirect(route('domain.dns.import', $domain->domain_id))
            ->assertSessionHas('zone_import.default_ttl', 7200);

        $this->assertSame(0, DnsRecord::where('domain_id', $domain->domain_id)->count());

        $this->actingAs(User::factory()->create())
            ->get(route('domain.dns.import', $domain->domain_id))
            ->assertOk()
            ->assertSee('192.0.2.10')
            ->assertSee('7200');
    }

    public function test_preview_reports_conflicts_with_stored_records(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();
        $this->record($domain, 'www', 'CNAME', 'example.com.');

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.import.preview', $domain->domain_id), [
                'zone_text' => $this->zoneText(),
            ])
            ->assertRedirect(route('domain.dns.import', $domain->domain_id))
            ->assertSessionHas('zone_import.conflicts');

        $conflicts = session('zone_import.conflicts');
        $this->assertCount(1, $conflicts);
        $this->assertStringContainsString('CNAME www', $conflicts[0]);
    }

    public function test_import_stores_records_and_syncs_the_zone(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();

        $dnsService = $this->createMock(DnsService::class);
        $dnsService->expects($this->exactly(2))->method('addRecord');
        $dnsService->method('parseZoneFile')->willReturnCallback(
            fn (string $text): array => (new DnsService)->parseZoneFile($text)
        );
        $this->app->instance(DnsService::class, $dnsService);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.import.store', $domain->domain_id), [
                'zone_text' => $this->zoneText(),
            ])
            ->assertRedirect(route('domain.show', $domain->domain_id))
            ->assertSessionHas('success', 'Imported 2 DNS records from the zone file.');

        $records = DnsRecord::where('domain_id', $domain->domain_id)->get();
        $this->assertCount(2, $records);
        $this->assertSame(7200, $records->firstWhere('zone', 'www')->ttl);
    }

    public function test_import_rejects_a_zone_with_a_conflict(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();
        $this->record($domain, 'www', 'CNAME', 'example.com.');

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.import.store', $domain->domain_id), [
                'zone_text' => $this->zoneText(),
            ])
            ->assertRedirect(route('domain.dns.import', $domain->domain_id))
            ->assertSessionHasErrors('zone_text');

        $this->assertSame(1, DnsRecord::where('domain_id', $domain->domain_id)->count());
    }

    public function test_invalid_zone_text_shows_a_parse_error(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.import.preview', $domain->domain_id), [
                'zone_text' => '$INCLUDE other.zone',
            ])
            ->assertRedirect(route('domain.dns.import', $domain->domain_id))
            ->assertSessionHasErrors('zone_text');
    }
}
