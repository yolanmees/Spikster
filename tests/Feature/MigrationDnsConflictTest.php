<?php

namespace Tests\Feature;

use App\Models\DnsRecord;
use App\Models\Domain;
use App\Models\Site;
use App\Services\MigrationImporterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MigrationDnsConflictTest extends TestCase
{
    use RefreshDatabase;

    private MigrationImporterService $importer;

    private Site $site;

    private Domain $domain;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importer = app(MigrationImporterService::class);
        $this->site = Site::factory()->create(['domain' => 'example.com']);
        $this->domain = Domain::factory()->forSite($this->site)->create(['domain' => 'example.com']);
    }

    public function test_stored_duplicate_record_is_skipped(): void
    {
        $this->record('www', 'A', '192.0.2.10');

        $result = $this->importer->import(['dns' => [$this->payload('www.example.com.', 'A', '192.0.2.10')]]);

        $this->assertSame(0, $result['success_count']);
        $this->assertSame(1, $result['fail_count']);
        $this->assertFalse($result['completed']);
        $this->assertSame(1, DnsRecord::count());
        $this->assertStringContainsString('duplicate A record', $result['log'][0]['message']);
    }

    public function test_duplicate_inside_import_batch_is_skipped(): void
    {
        $result = $this->importer->import([
            'dns' => [
                $this->payload('www', 'A', '192.0.2.10'),
                $this->payload('WWW.example.com.', 'a', '192.0.2.10'),
            ],
        ]);

        $this->assertSame(1, $result['success_count']);
        $this->assertSame(1, $result['fail_count']);
        $this->assertSame(1, DnsRecord::count());
        $this->assertStringContainsString('duplicate A record', $result['log'][0]['message']);
    }

    public function test_cname_clash_with_stored_record_is_skipped(): void
    {
        $this->record('www', 'A', '192.0.2.10');

        $result = $this->importer->import(['dns' => [$this->payload('www', 'CNAME', 'app.example.com.')]]);

        $this->assertSame(1, $result['fail_count']);
        $this->assertSame(1, DnsRecord::count());
        $this->assertStringContainsString('CNAME record cannot share', $result['log'][0]['message']);
    }

    public function test_record_where_cname_exists_is_skipped(): void
    {
        $this->record('www', 'CNAME', 'app.example.com.');

        $result = $this->importer->import(['dns' => [$this->payload('www', 'TXT', 'hello')]]);

        $this->assertSame(1, $result['fail_count']);
        $this->assertSame(1, DnsRecord::count());
        $this->assertStringContainsString('CNAME record cannot share', $result['log'][0]['message']);
    }

    public function test_cname_at_zone_apex_is_skipped(): void
    {
        $result = $this->importer->import(['dns' => [$this->payload('@', 'CNAME', 'app.example.com.')]]);

        $this->assertSame(1, $result['fail_count']);
        $this->assertSame(0, DnsRecord::count());
        $this->assertStringContainsString('zone apex', $result['log'][0]['message']);
    }

    public function test_self_referencing_cname_is_skipped(): void
    {
        $result = $this->importer->import(['dns' => [$this->payload('www', 'CNAME', 'www.example.com.')]]);

        $this->assertSame(1, $result['fail_count']);
        $this->assertSame(0, DnsRecord::count());
        $this->assertStringContainsString('point to itself', $result['log'][0]['message']);
    }

    public function test_valid_records_are_still_imported(): void
    {
        $result = $this->importer->import([
            'dns' => [
                $this->payload('www', 'A', '192.0.2.10'),
                $this->payload('www', 'AAAA', '2001:db8::1'),
                $this->payload('api', 'CNAME', 'app.example.com.'),
            ],
        ]);

        $this->assertSame(3, $result['success_count']);
        $this->assertSame(0, $result['fail_count']);
        $this->assertTrue($result['completed']);
        $this->assertSame(3, DnsRecord::count());
    }

    public function test_dry_run_reports_dns_conflicts(): void
    {
        $this->record('mail', 'A', '192.0.2.20');

        $report = $this->importer->getDryRunReport([
            'dns' => [
                $this->payload('www', 'A', '192.0.2.10'),
                $this->payload('www', 'A', '192.0.2.10'),
                $this->payload('@', 'CNAME', 'app.example.com.'),
            ],
        ]);

        $this->assertCount(2, $report['dns_conflicts']);
        $this->assertStringContainsString('duplicate A record', $report['dns_conflicts'][0]);
        $this->assertStringContainsString('zone apex', $report['dns_conflicts'][1]);
        $this->assertStringContainsString('DNS conflicts detected', $report['dns_warning']);
        $this->assertSame(3, $report['breakdown']['dns_records']);
        $this->assertSame(1, DnsRecord::count());
    }

    private function payload(string $zone, string $type, string $value): array
    {
        return [
            'domain_id' => $this->domain->domain_id,
            'site_id' => $this->site->site_id,
            'zone' => $zone,
            'type' => $type,
            'value' => $value,
        ];
    }

    private function record(string $zone, string $type, string $value): DnsRecord
    {
        return DnsRecord::create([
            'domain_id' => $this->domain->domain_id,
            'site_id' => $this->site->site_id,
            'type' => $type,
            'zone' => $zone,
            'value' => $value,
            'ttl' => 3600,
        ]);
    }
}
