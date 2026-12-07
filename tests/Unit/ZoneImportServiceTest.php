<?php

namespace Tests\Unit;

use App\Models\DnsRecord;
use App\Models\Domain;
use App\Models\Site;
use App\Services\DnsService;
use App\Services\ZoneImportService;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class ZoneImportServiceTest extends TestCase
{
    private function zoneText(): string
    {
        return implode("\n", [
            '$TTL 7200',
            '@ IN A 192.0.2.10',
            'www IN A 192.0.2.11',
        ]);
    }

    public function test_import_rolls_back_created_records_when_the_zone_sync_fails(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();

        $calls = 0;
        $dns = $this->createMock(DnsService::class);
        $dns->method('parseZoneFile')->willReturnCallback(
            fn (string $text): array => (new DnsService)->parseZoneFile($text)
        );
        $dns->method('addRecord')->willReturnCallback(
            function () use (&$calls): string {
                $calls++;
                if ($calls === 2) {
                    throw new \Exception('zone file locked');
                }

                return '';
            }
        );
        $dns->expects($this->exactly(2))->method('deleteRecord');
        $this->app->instance(DnsService::class, $dns);

        try {
            $this->app->make(ZoneImportService::class)->import($domain, $this->zoneText());
            $this->fail('A failed zone sync was accepted.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('zone file locked', $e->getMessage());
        }

        $this->assertSame(0, DnsRecord::where('domain_id', $domain->domain_id)->count());
    }

    public function test_preview_reports_a_parser_error_as_bad_input(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();

        try {
            $this->app->make(ZoneImportService::class)->preview($domain, '$ORIGIN example.com.');
            $this->fail('An unsafe directive was accepted.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('ORIGIN', $e->getMessage());
        }
    }
}
