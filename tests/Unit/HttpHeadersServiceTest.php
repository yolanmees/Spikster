<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\HttpHeadersService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HttpHeadersServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_normalize_trims_names_and_values(): void
    {
        $this->assertSame(
            [['name' => 'X-Frame-Options', 'value' => 'SAMEORIGIN']],
            HttpHeadersService::normalize([['name' => '  X-Frame-Options  ', 'value' => ' SAMEORIGIN ']])
        );
        $this->assertSame([], HttpHeadersService::normalize([]));
    }

    public function test_normalize_rejects_invalid_names(): void
    {
        foreach (['', 'X; deny all', 'X Test', '$http_header'] as $name) {
            try {
                HttpHeadersService::normalize([['name' => $name, 'value' => 'on']]);
                $this->fail("Header name {$name} should be rejected");
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('Invalid header name', $e->getMessage());
            }
        }
    }

    public function test_normalize_rejects_invalid_values(): void
    {
        foreach (['', "foo\nbar", 'foo; add_header X y;', '$proxy_add_x_forwarded_for'] as $value) {
            try {
                HttpHeadersService::normalize([['name' => 'X-Test', 'value' => $value]]);
                $this->fail("Header value {$value} should be rejected");
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('Invalid header value', $e->getMessage());
            }
        }
    }

    public function test_normalize_rejects_duplicate_names_case_insensitive(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        HttpHeadersService::normalize([
            ['name' => 'X-Test', 'value' => 'one'],
            ['name' => 'x-test', 'value' => 'two'],
        ]);
    }

    public function test_normalize_rejects_reserved_security_header(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        HttpHeadersService::normalize([['name' => 'Strict-Transport-Security', 'value' => 'max-age=1']]);
    }

    public function test_normalize_rejects_too_many_headers(): void
    {
        $rules = [];
        for ($i = 0; $i <= HttpHeadersService::MAX_HEADERS; $i++) {
            $rules[] = ['name' => 'X-Test-'.$i, 'value' => 'on'];
        }

        $this->expectException(\InvalidArgumentException::class);
        HttpHeadersService::normalize($rules);
    }

    public function test_saving_headers_calls_daemon_and_stores_state(): void
    {
        $site = Site::factory()->create(['http_headers' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setHttpHeaders')
            ->with($site->username, [['name' => 'X-Frame-Options', 'value' => 'SAMEORIGIN']])
            ->willReturn(true);

        $service = new HttpHeadersService($daemon);

        $this->assertTrue($service->save($site, [['name' => 'X-Frame-Options', 'value' => 'SAMEORIGIN']]));
        $this->assertSame(
            [['name' => 'X-Frame-Options', 'value' => 'SAMEORIGIN']],
            $site->fresh()->http_headers
        );
    }

    public function test_clearing_headers_sends_an_empty_list(): void
    {
        $site = Site::factory()->create(['http_headers' => [['name' => 'X-Test', 'value' => 'on']]]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setHttpHeaders')
            ->with($site->username, [])
            ->willReturn(true);

        $service = new HttpHeadersService($daemon);

        $this->assertTrue($service->save($site, []));
        $this->assertSame([], $site->fresh()->http_headers);
    }

    public function test_daemon_failure_keeps_old_state(): void
    {
        $site = Site::factory()->create(['http_headers' => [['name' => 'X-Test', 'value' => 'on']]]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setHttpHeaders')->willReturn(false);

        $service = new HttpHeadersService($daemon);

        $this->assertFalse($service->save($site, [['name' => 'X-New', 'value' => 'on']]));
        $this->assertSame([['name' => 'X-Test', 'value' => 'on']], $site->fresh()->http_headers);
    }

    public function test_daemon_exception_keeps_old_state(): void
    {
        $site = Site::factory()->create(['http_headers' => [['name' => 'X-Test', 'value' => 'on']]]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setHttpHeaders')->willThrowException(new \RuntimeException('daemon down'));

        $service = new HttpHeadersService($daemon);

        $this->assertFalse($service->save($site, [['name' => 'X-New', 'value' => 'on']]));
        $this->assertSame([['name' => 'X-Test', 'value' => 'on']], $site->fresh()->http_headers);
    }

    public function test_rules_ignore_broken_stored_entries(): void
    {
        $site = Site::factory()->create(['http_headers' => [
            ['name' => 'X-Frame-Options', 'value' => 'SAMEORIGIN'],
            ['name' => 'X-Frame-Options', 'value' => 'DENY'],
            ['name' => 'Strict-Transport-Security', 'value' => 'max-age=1'],
            ['name' => 'X; deny all', 'value' => 'on'],
            'broken',
        ]]);

        $this->assertSame(
            [['name' => 'X-Frame-Options', 'value' => 'SAMEORIGIN']],
            HttpHeadersService::rules($site)
        );
    }

    public function test_panel_site_cannot_be_changed(): void
    {
        $site = Site::factory()->create(['panel' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setHttpHeaders');

        $service = new HttpHeadersService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->save($site, [['name' => 'X-Test', 'value' => 'on']]);
    }
}
