<?php

namespace Tests\Unit;

use App\Models\Domain;
use App\Services\DnsService;
use App\Services\DomainService;
use Tests\TestCase;

class DnsSoaSettingsTest extends TestCase
{
    private string $zoneDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->zoneDirectory = sys_get_temp_dir().'/spikster-soa-'.bin2hex(random_bytes(6));
        mkdir($this->zoneDirectory);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->zoneDirectory.'/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->zoneDirectory);

        parent::tearDown();
    }

    public function test_soa_defaults_match_the_classic_zone_values(): void
    {
        $domain = new Domain(['domain' => 'example.com']);

        $settings = (new DomainService)->soaSettings($domain);

        $this->assertSame('ns1.example.com.', $settings['primary_ns']);
        $this->assertSame('hostmaster@example.com', $settings['hostmaster']);
        $this->assertSame(3600, $settings['refresh']);
        $this->assertSame(1800, $settings['retry']);
        $this->assertSame(604800, $settings['expire']);
        $this->assertSame(86400, $settings['minimum']);
    }

    public function test_stored_soa_values_override_the_defaults(): void
    {
        $domain = new Domain([
            'domain' => 'example.com',
            'soa_primary_ns' => 'ns5.example.net.',
            'soa_hostmaster' => 'admin@example.net',
            'soa_refresh' => 7200,
            'soa_retry' => 900,
            'soa_expire' => 1209600,
            'soa_minimum' => 600,
        ]);

        $settings = (new DomainService)->soaSettings($domain);

        $this->assertSame('ns5.example.net.', $settings['primary_ns']);
        $this->assertSame('admin@example.net', $settings['hostmaster']);
        $this->assertSame(7200, $settings['refresh']);
        $this->assertSame(900, $settings['retry']);
        $this->assertSame(1209600, $settings['expire']);
        $this->assertSame(600, $settings['minimum']);
    }

    public function test_soa_settings_can_be_cleared(): void
    {
        $domain = Domain::factory()->create([
            'soa_primary_ns' => 'ns5.example.net.',
            'soa_refresh' => 7200,
        ]);

        (new DomainService)->updateSoaSettings($domain, [
            'primary_ns' => null,
            'hostmaster' => null,
            'refresh' => null,
            'retry' => null,
            'expire' => null,
            'minimum' => null,
        ]);

        $this->assertNull($domain->fresh()->soa_primary_ns);
        $this->assertNull($domain->fresh()->soa_refresh);
    }

    public function test_update_soa_rewrites_the_record_and_bumps_the_serial(): void
    {
        $serial = date('Ymd').'01';
        $zoneFile = $this->zoneDirectory.'/example.com';
        file_put_contents($zoneFile, implode(PHP_EOL, [
            '$TTL    86400',
            '@       IN      SOA     ns1.example.com. hostmaster.example.com. (',
            '                                '.$serial.' ; serial',
            '                                3600 ; refresh',
            '                                1800 ; retry',
            '                                604800 ; expire',
            '                                86400 ) ; minimum',
            'www     3600    IN      A       192.0.2.10',
            '',
        ]));

        $result = (new DnsService($this->zoneDirectory))->updateSoa('example.com', [
            'primary_ns' => 'ns2.example.com.',
            'hostmaster' => 'admin@example.com',
            'refresh' => 7200,
            'retry' => 900,
            'expire' => 1209600,
            'minimum' => 600,
        ]);

        $contents = (string) file_get_contents($zoneFile);
        $this->assertStringContainsString('"code":0', $result);
        $this->assertStringContainsString('ns2.example.com. admin.example.com. (', $contents);
        $this->assertStringContainsString(date('Ymd').'02 ; serial', $contents);
        $this->assertStringContainsString('7200 ; refresh', $contents);
        $this->assertStringContainsString('900 ; retry', $contents);
        $this->assertStringContainsString('1209600 ; expire', $contents);
        $this->assertStringContainsString('600 ) ; minimum', $contents);
        $this->assertStringContainsString('192.0.2.10', $contents);
    }

    public function test_update_soa_rejects_invalid_values_and_missing_zones(): void
    {
        $service = new DnsService($this->zoneDirectory);
        $settings = [
            'primary_ns' => 'ns1.example.com.',
            'hostmaster' => 'hostmaster@example.com',
            'refresh' => 3600,
            'retry' => 1800,
            'expire' => 604800,
            'minimum' => 86400,
        ];

        try {
            $service->updateSoa('-bad-zone-', $settings);
            $this->fail('Invalid zone name was accepted.');
        } catch (\Exception $e) {
            $this->assertSame('Invalid zone name.', $e->getMessage());
        }

        try {
            $service->updateSoa('example.com', [...$settings, 'primary_ns' => 'bad_name']);
            $this->fail('Invalid nameserver was accepted.');
        } catch (\Exception $e) {
            $this->assertStringContainsString('Primary nameserver', $e->getMessage());
        }

        try {
            $service->updateSoa('example.com', [...$settings, 'refresh' => 30]);
            $this->fail('Invalid refresh timer was accepted.');
        } catch (\Exception $e) {
            $this->assertStringContainsString('refresh', $e->getMessage());
        }

        try {
            $service->updateSoa('example.com', $settings);
            $this->fail('Missing zone file was accepted.');
        } catch (\Exception $e) {
            $this->assertSame('Zone file not found.', $e->getMessage());
        }
    }
}
