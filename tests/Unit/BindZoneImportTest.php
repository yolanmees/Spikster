<?php

namespace Tests\Unit;

use App\Services\DnsService;
use Tests\TestCase;

class BindZoneImportTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function parseResult(string $zone): array
    {
        return (new DnsService)->parseZoneFile($zone);
    }

    public function test_parses_a_standard_zone_file(): void
    {
        $zone = implode("\n", [
            '; sample zone',
            '$TTL 7200',
            '@   IN  SOA ns1.example.com. hostmaster.example.com. (',
            '        2026120301 ; serial',
            '        3600       ; refresh',
            '        1800       ; retry',
            '        604800     ; expire',
            '        86400 )    ; minimum',
            '@   IN  NS  ns1.example.com.',
            'www IN  A   192.0.2.10',
            'mail 3600 IN MX 10 mail.example.com.',
            'txt IN  TXT "hello world" ; comment after value',
            '',
        ]);

        $parsed = (new DnsService)->parseZoneFile($zone);

        $this->assertSame(7200, $parsed['default_ttl']);
        $this->assertSame('ns1.example.com', $parsed['soa']['primary_ns']);
        $this->assertSame('hostmaster.example.com', $parsed['soa']['hostmaster']);
        $this->assertSame(2026120301, $parsed['soa']['serial']);
        $this->assertSame(3600, $parsed['soa']['refresh']);
        $this->assertSame(1800, $parsed['soa']['retry']);
        $this->assertSame(604800, $parsed['soa']['expire']);
        $this->assertSame(86400, $parsed['soa']['minimum']);
        $this->assertCount(4, $parsed['records']);
        $this->assertSame(['name' => '@', 'ttl' => null, 'type' => 'NS', 'value' => 'ns1.example.com.', 'priority' => null], $parsed['records'][0]);
        $this->assertSame(['name' => 'www', 'ttl' => null, 'type' => 'A', 'value' => '192.0.2.10', 'priority' => null], $parsed['records'][1]);
        $this->assertSame(3600, $parsed['records'][2]['ttl']);
        $this->assertSame(10, $parsed['records'][2]['priority']);
        $this->assertSame('MX', $parsed['records'][2]['type']);
        $this->assertSame('"hello world"', $parsed['records'][3]['value']);
    }

    public function test_parses_a_single_line_soa_without_a_default_ttl(): void
    {
        $zone = '@ IN SOA ns1.example.com. hostmaster.example.com. ( 2026120301 3600 1800 604800 86400 )';

        $parsed = (new DnsService)->parseZoneFile($zone);

        $this->assertNull($parsed['default_ttl']);
        $this->assertSame('ns1.example.com', $parsed['soa']['primary_ns']);
        $this->assertSame(2026120301, $parsed['soa']['serial']);
        $this->assertSame([], $parsed['records']);
    }

    public function test_rejects_unsupported_directives_and_bracketed_names(): void
    {
        $service = new DnsService;

        try {
            $service->parseZoneFile('$INCLUDE other.zone');
            $this->fail('INCLUDE directive was accepted.');
        } catch (\Exception $e) {
            $this->assertStringContainsString('INCLUDE directives cannot be imported', $e->getMessage());
        }

        try {
            $service->parseZoneFile('$GENERATE 1-10 host$ A 192.0.2.1');
            $this->fail('GENERATE directive was accepted.');
        } catch (\Exception $e) {
            $this->assertStringContainsString('GENERATE directives cannot be imported', $e->getMessage());
        }

        try {
            $service->parseZoneFile('$ORIGIN example.com.');
            $this->fail('ORIGIN directive was accepted.');
        } catch (\Exception $e) {
            $this->assertStringContainsString('ORIGIN directives cannot be imported', $e->getMessage());
        }

        try {
            $service->parseZoneFile('[0-9] IN A 192.0.2.1');
            $this->fail('Bracketed owner was accepted.');
        } catch (\Exception $e) {
            $this->assertStringContainsString('bracketed owner names', $e->getMessage());
        }
    }

    public function test_rejects_unsupported_types_and_bad_timers(): void
    {
        $service = new DnsService;

        $parsed = $service->parseZoneFile('www IN PTR other.example.com.');
        $this->assertSame('PTR', $parsed['records'][0]['type']);

        try {
            $service->parseZoneFile('$TTL 10');
            $this->fail('Invalid TTL was accepted.');
        } catch (\Exception $e) {
            $this->assertStringContainsString('TTL must be between', $e->getMessage());
        }

        try {
            $service->parseZoneFile('@ IN SOA ns1.example.com. hostmaster.example.com. ( 2026120301 30 1800 604800 86400 )');
            $this->fail('Invalid SOA timer was accepted.');
        } catch (\Exception $e) {
            $this->assertStringContainsString('TTL must be between', $e->getMessage());
        }

        try {
            $service->parseZoneFile('@ IN SOA ns1.example.com. hostmaster.example.com. (');
            $this->fail('Incomplete SOA was accepted.');
        } catch (\Exception $e) {
            $this->assertSame('SOA record is incomplete.', $e->getMessage());
        }
    }
}
