<?php

namespace Tests\Unit;

use App\Services\DnsService;
use Tests\TestCase;

class BindZoneExportTest extends TestCase
{
    /**
     * @return array{primary_ns: string, hostmaster: string, refresh: int, retry: int, expire: int, minimum: int}
     */
    private function settings(): array
    {
        return [
            'primary_ns' => 'ns1.example.com.',
            'hostmaster' => 'hostmaster@example.com',
            'refresh' => 3600,
            'retry' => 1800,
            'expire' => 604800,
            'minimum' => 86400,
        ];
    }

    public function test_exports_ttl_soa_and_records(): void
    {
        $zone = (new DnsService)->exportZone('example.com', [
            ['name' => '@', 'ttl' => null, 'type' => 'A', 'value' => '192.0.2.10', 'priority' => null],
            ['name' => 'www', 'ttl' => 1800, 'type' => 'CNAME', 'value' => 'example.com.', 'priority' => null],
            ['name' => 'mail', 'ttl' => null, 'type' => 'MX', 'value' => 'mail.example.com.', 'priority' => 10],
            ['name' => 'txt', 'ttl' => null, 'type' => 'TXT', 'value' => 'hello world', 'priority' => null],
            ['name' => '@', 'ttl' => null, 'type' => 'SOA', 'value' => 'old.example.com.', 'priority' => null],
        ], 7200, $this->settings());

        $this->assertStringStartsWith('$TTL 7200', $zone);
        $this->assertStringContainsString('SOA     ns1.example.com. hostmaster.example.com. (', $zone);
        $this->assertStringContainsString('; serial', $zone);
        $this->assertStringContainsString('A      192.0.2.10', $zone);
        $this->assertStringContainsString('1800   IN', $zone);
        $this->assertStringContainsString('MX     10 mail.example.com.', $zone);
        $this->assertStringContainsString('TXT    "hello world"', $zone);
        $this->assertSame(1, substr_count($zone, ' SOA '));
    }

    public function test_exported_zone_can_be_imported_again(): void
    {
        $service = new DnsService;
        $zone = $service->exportZone('example.com', [
            ['name' => '@', 'ttl' => null, 'type' => 'A', 'value' => '192.0.2.10', 'priority' => null],
            ['name' => 'www.example.com', 'ttl' => 1800, 'type' => 'CNAME', 'value' => 'example.com.', 'priority' => null],
            ['name' => 'mail.example.com', 'ttl' => null, 'type' => 'MX', 'value' => 'mail.example.com.', 'priority' => 10],
            ['name' => 'txt', 'ttl' => null, 'type' => 'TXT', 'value' => 'hello world', 'priority' => null],
        ], 7200, $this->settings());

        $parsed = $service->parseZoneFile($zone);

        $this->assertSame(7200, $parsed['default_ttl']);
        $this->assertSame('ns1.example.com', $parsed['soa']['primary_ns']);
        $this->assertSame('hostmaster.example.com', $parsed['soa']['hostmaster']);
        $this->assertSame(3600, $parsed['soa']['refresh']);
        $this->assertSame(604800, $parsed['soa']['expire']);
        $this->assertCount(4, $parsed['records']);
        $this->assertSame('@', $parsed['records'][0]['name']);
        $this->assertSame(7200, $parsed['records'][0]['ttl']);
        $this->assertSame('192.0.2.10', $parsed['records'][0]['value']);
        $this->assertSame(1800, $parsed['records'][1]['ttl']);
        $this->assertSame('www.example.com', $parsed['records'][1]['name']);
        $this->assertSame('mail.example.com', $parsed['records'][2]['name']);
        $this->assertSame(10, $parsed['records'][2]['priority']);
        $this->assertSame('"hello world"', $parsed['records'][3]['value']);
    }

    public function test_uses_classic_defaults_when_no_settings_are_given(): void
    {
        $zone = (new DnsService)->exportZone('example.com', []);

        $this->assertStringStartsWith('$TTL 3600', $zone);
        $this->assertStringContainsString('ns1.example.com. hostmaster.example.com. (', $zone);
        $this->assertSame(3600, (new DnsService)->parseZoneFile($zone)['soa']['refresh']);
    }

    public function test_rejects_unsafe_records(): void
    {
        $service = new DnsService;

        try {
            $service->exportZone('example.com', [
                ['name' => 'www', 'ttl' => null, 'type' => 'A', 'value' => "192.0.2.1\n@ IN A 192.0.2.2", 'priority' => null],
            ]);
            $this->fail('A multiline value was accepted.');
        } catch (\Exception $e) {
            $this->assertStringContainsString('single line', $e->getMessage());
        }

        try {
            $service->exportZone('example.com', [
                ['name' => 'bad name', 'ttl' => null, 'type' => 'A', 'value' => '192.0.2.1', 'priority' => null],
            ]);
            $this->fail('An invalid owner name was accepted.');
        } catch (\Exception $e) {
            $this->assertStringContainsString('Invalid record name', $e->getMessage());
        }

        try {
            $service->exportZone('example.com', [
                ['name' => 'www', 'ttl' => null, 'type' => 'BOGUS', 'value' => 'x', 'priority' => null],
            ]);
            $this->fail('An unsupported type was accepted.');
        } catch (\Exception $e) {
            $this->assertStringContainsString('Unsupported DNS record type', $e->getMessage());
        }
    }
}
