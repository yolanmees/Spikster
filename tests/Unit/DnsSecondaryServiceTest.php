<?php

namespace Tests\Unit;

use App\Services\DnsSecondaryService;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use Tests\TestCase;

class DnsSecondaryServiceTest extends TestCase
{
    private string $keyDirectory;

    private string $zoneDirectory;

    private DnsSecondaryService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $base = sys_get_temp_dir().'/dns-secondary-'.bin2hex(random_bytes(6));
        $this->keyDirectory = $base.'/keys';
        $this->zoneDirectory = $base.'/zones';
        $this->service = new DnsSecondaryService($this->keyDirectory, $this->zoneDirectory);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(dirname($this->keyDirectory));
        parent::tearDown();
    }

    public function test_configure_generates_key_and_both_snippets(): void
    {
        $result = $this->service->configure('example.com', ['192.0.2.10', '192.0.2.11'], '192.0.2.1');

        $this->assertSame('example.com', $result['zone']);
        $this->assertSame('tsig-example-com', $result['key_name']);
        $this->assertSame(['192.0.2.10', '192.0.2.11'], $result['secondaries']);
        $this->assertStringContainsString('algorithm hmac-sha256;', $result['master_config']);
        $this->assertStringContainsString('allow-transfer { key "tsig-example-com"; };', $result['master_config']);
        $this->assertStringContainsString('192.0.2.10 key "tsig-example-com";', $result['master_config']);
        $this->assertStringContainsString('notify yes;', $result['master_config']);
        $this->assertStringContainsString('type slave;', $result['secondary_config']);
        $this->assertStringContainsString('masters { 192.0.2.1; };', $result['secondary_config']);
        $this->assertFileExists($this->keyDirectory.'/tsig-example-com.key');
        $this->assertFileExists($this->zoneDirectory.'/example.com.secondary.conf');
        $this->assertSame(0600, fileperms($this->keyDirectory.'/tsig-example-com.key') & 0777);
    }

    public function test_key_is_reused_when_secondaries_change(): void
    {
        $first = $this->service->configure('example.com', ['192.0.2.10'], '192.0.2.1');
        $second = $this->service->configure('example.com', ['192.0.2.20'], '192.0.2.1');

        $this->assertSame($first['secret'], $second['secret']);
        $this->assertStringContainsString('192.0.2.20', $second['master_config']);
        $this->assertStringNotContainsString('192.0.2.10', $second['master_config']);
    }

    public function test_duplicate_secondary_ips_are_removed(): void
    {
        $result = $this->service->configure('example.com', ['192.0.2.10', '192.0.2.10', ''], '192.0.2.1');

        $this->assertSame(['192.0.2.10'], $result['secondaries']);
    }

    public function test_status_returns_null_before_configuration(): void
    {
        $this->assertNull($this->service->status('example.com'));
    }

    public function test_status_reads_saved_configuration(): void
    {
        $this->service->configure('example.com', ['192.0.2.10'], '192.0.2.1');

        $status = $this->service->status('example.com');

        $this->assertNotNull($status);
        $this->assertSame('tsig-example-com', $status['key_name']);
        $this->assertStringContainsString('allow-transfer', $status['master_config']);
    }

    public function test_invalid_zone_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid zone name.');

        $this->service->configure('-invalid-zone-', ['192.0.2.10'], '192.0.2.1');
    }

    public function test_empty_secondary_list_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('at least one secondary');

        $this->service->configure('example.com', [''], '192.0.2.1');
    }

    public function test_too_many_secondaries_are_rejected(): void
    {
        $hosts = [];
        for ($i = 1; $i <= 14; $i++) {
            $hosts[] = '192.0.2.'.$i;
        }

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('At most 13');

        $this->service->configure('example.com', $hosts, '192.0.2.1');
    }

    public function test_secondary_must_be_an_ip_address(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Secondary server must be an IP address.');

        $this->service->configure('example.com', ['not-an-ip'], '192.0.2.1');
    }

    public function test_primary_must_be_an_ip_address(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Primary server must be an IP address.');

        $this->service->configure('example.com', ['192.0.2.10'], 'bad-address');
    }

    public function test_command_characters_cannot_reach_the_config(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->configure('example.com', ['192.0.2.10; rm -rf /'], '192.0.2.1');
    }
}
