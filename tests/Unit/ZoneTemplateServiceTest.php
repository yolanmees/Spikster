<?php

namespace Tests\Unit;

use App\Models\DnsRecord;
use App\Models\DnsZoneTemplate;
use App\Models\Domain;
use App\Models\Site;
use App\Services\ZoneTemplateService;
use InvalidArgumentException;
use Tests\TestCase;

class ZoneTemplateServiceTest extends TestCase
{
    private function domain(int $ttl = 7200): Domain
    {
        return Domain::factory()->forSite(Site::factory()->create())->create(['default_ttl' => $ttl]);
    }

    private function record(Domain $domain, string $name, string $type, string $value, ?int $ttl = 1800, ?int $priority = null): void
    {
        DnsRecord::create([
            'domain_id' => $domain->domain_id,
            'site_id' => $domain->site_id,
            'ttl' => $ttl,
            'zone' => $name,
            'type' => $type,
            'value' => $value,
            'priority' => $priority,
        ]);
    }

    public function test_snapshot_copies_records_and_default_ttl(): void
    {
        $domain = $this->domain();
        $this->record($domain, '@', 'A', '192.0.2.10');
        $this->record($domain, 'mail', 'MX', 'mail.example.com.', 3600, 10);

        $snapshot = app(ZoneTemplateService::class)->snapshot($domain);

        $this->assertSame(7200, $snapshot['default_ttl']);
        $this->assertCount(2, $snapshot['records']);
        $this->assertSame([
            'name' => '@',
            'ttl' => 1800,
            'type' => 'A',
            'value' => '192.0.2.10',
            'priority' => null,
        ], $snapshot['records'][0]);
        $this->assertSame(10, $snapshot['records'][1]['priority']);
    }

    public function test_save_refreshes_a_template_with_the_same_name(): void
    {
        $domain = $this->domain();
        $this->record($domain, 'www', 'A', '192.0.2.10');
        $service = app(ZoneTemplateService::class);

        $first = $service->save($domain, 'web', 'First version');
        $this->record($domain, 'api', 'A', '192.0.2.20');
        $second = $service->save($domain, 'web', 'Second version');

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, DnsZoneTemplate::count());
        $this->assertSame('Second version', $second->description);
        $this->assertCount(2, $second->records);
        $this->assertSame(7200, $second->default_ttl);
    }

    public function test_empty_zone_cannot_be_saved(): void
    {
        $domain = $this->domain();

        try {
            app(ZoneTemplateService::class)->save($domain, 'empty');
            $this->fail('An empty zone was saved.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('no records', $e->getMessage());
        }

        $this->assertSame(0, DnsZoneTemplate::count());
    }

    public function test_normalize_deduplicates_records(): void
    {
        $record = ['name' => 'www', 'ttl' => 1800, 'type' => 'A', 'value' => '192.0.2.10', 'priority' => null];

        $result = ZoneTemplateService::normalize([$record, $record, [
            'name' => 'www', 'ttl' => null, 'type' => 'AAAA', 'value' => '2001:db8::1', 'priority' => null,
        ]]);

        $this->assertCount(2, $result);
        $this->assertSame('AAAA', $result[1]['type']);
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function assertRejected(array $record): void
    {
        try {
            ZoneTemplateService::normalize([$record]);
            $this->fail('An invalid record was accepted.');
        } catch (InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }
    }

    public function test_normalize_rejects_unsafe_records(): void
    {
        $this->assertRejected(['name' => '../etc', 'ttl' => null, 'type' => 'A', 'value' => '192.0.2.10', 'priority' => null]);
        $this->assertRejected(['name' => 'www', 'ttl' => null, 'type' => 'INJECT', 'value' => '192.0.2.10', 'priority' => null]);
        $this->assertRejected(['name' => 'www', 'ttl' => null, 'type' => 'A', 'value' => "192.0.2.10\nX", 'priority' => null]);
        $this->assertRejected(['name' => 'www', 'ttl' => 10, 'type' => 'A', 'value' => '192.0.2.10', 'priority' => null]);
        $this->assertRejected(['name' => 'mail', 'ttl' => null, 'type' => 'MX', 'value' => 'mail.example.com.', 'priority' => 99999]);
    }

    public function test_normalize_limits_the_number_of_records(): void
    {
        $records = [];
        for ($i = 0; $i <= ZoneTemplateService::MAX_RECORDS; $i++) {
            $records[] = ['name' => 'host'.$i, 'ttl' => null, 'type' => 'A', 'value' => '192.0.2.'.$i, 'priority' => null];
        }

        try {
            ZoneTemplateService::normalize($records);
            $this->fail('Too many records were accepted.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('at most', $e->getMessage());
        }
    }

    public function test_records_reads_a_saved_template(): void
    {
        $template = DnsZoneTemplate::create([
            'name' => 'web',
            'records' => [['name' => 'www', 'ttl' => 1800, 'type' => 'a', 'value' => '192.0.2.10', 'priority' => null]],
            'default_ttl' => 3600,
        ]);

        $records = app(ZoneTemplateService::class)->records($template);

        $this->assertCount(1, $records);
        $this->assertSame('A', $records[0]['type']);
    }
}
