<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\CorsService;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CorsServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_normalize_trims_and_uppercases_values(): void
    {
        $this->assertSame(
            ['origins' => ['https://example.com'], 'methods' => ['GET', 'POST']],
            CorsService::normalize([' https://example.com '], [' get ', 'POST'])
        );
        $this->assertSame(
            ['origins' => [], 'methods' => []],
            CorsService::normalize([], [])
        );
    }

    public function test_normalize_rejects_unsafe_origins(): void
    {
        foreach (['', 'example.com', 'https://example.com; deny all', '$http_origin', "https://a.com\nhttps://b.com"] as $origin) {
            try {
                CorsService::normalize([$origin], ['GET']);
                $this->fail("Origin {$origin} should be rejected");
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('Invalid origin', $e->getMessage());
            }
        }
    }

    public function test_normalize_rejects_unknown_methods(): void
    {
        foreach (['', 'TRACE', 'GET; deny all', '$method', '123'] as $method) {
            try {
                CorsService::normalize(['https://example.com'], [$method]);
                $this->fail("Method {$method} should be rejected");
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('Invalid method', $e->getMessage());
            }
        }
    }

    public function test_normalize_rejects_wildcard_mixed_with_other_origins(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        CorsService::normalize(['*', 'https://example.com'], ['GET']);
    }

    public function test_normalize_rejects_duplicates(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        CorsService::normalize(['https://example.com', 'https://example.com'], ['GET']);
    }

    public function test_normalize_rejects_too_many_origins(): void
    {
        $origins = [];
        for ($i = 0; $i <= CorsService::MAX_ORIGINS; $i++) {
            $origins[] = 'https://example'.$i.'.com';
        }

        $this->expectException(\InvalidArgumentException::class);
        CorsService::normalize($origins, ['GET']);
    }

    public function test_saving_cors_calls_daemon_and_stores_state(): void
    {
        $site = Site::factory()->create(['cors' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setCors')
            ->with($site->username, ['https://example.com'], ['GET', 'POST'])
            ->willReturn(true);

        $service = new CorsService($daemon);

        $this->assertTrue($service->save($site, ['https://example.com'], ['GET', 'post']));
        $this->assertSame(
            ['origins' => ['https://example.com'], 'methods' => ['GET', 'POST']],
            $site->fresh()->cors
        );
    }

    public function test_clearing_cors_sends_empty_lists(): void
    {
        $site = Site::factory()->create(['cors' => ['origins' => ['*'], 'methods' => ['GET']]]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setCors')
            ->with($site->username, [], [])
            ->willReturn(true);

        $service = new CorsService($daemon);

        $this->assertTrue($service->save($site, [], []));
        $this->assertNull($site->fresh()->cors);
    }

    public function test_daemon_failure_keeps_old_state(): void
    {
        $site = Site::factory()->create(['cors' => ['origins' => ['*'], 'methods' => ['GET']]]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setCors')->willReturn(false);

        $service = new CorsService($daemon);

        $this->assertFalse($service->save($site, ['https://example.com'], ['GET']));
        $this->assertSame(['origins' => ['*'], 'methods' => ['GET']], $site->fresh()->cors);
    }

    public function test_daemon_exception_keeps_old_state(): void
    {
        $site = Site::factory()->create(['cors' => ['origins' => ['*'], 'methods' => ['GET']]]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setCors')->willThrowException(new \RuntimeException('daemon down'));

        $service = new CorsService($daemon);

        $this->assertFalse($service->save($site, [], []));
        $this->assertSame(['origins' => ['*'], 'methods' => ['GET']], $site->fresh()->cors);
    }

    public function test_rules_ignore_broken_stored_entries(): void
    {
        $site = Site::factory()->create(['cors' => [
            'origins' => ['https://example.com', '$origin', 'bad', 'https://example.com'],
            'methods' => ['GET', 'TRACE', 'get', 'POST'],
        ]]);

        $this->assertSame(
            ['origins' => ['https://example.com'], 'methods' => ['GET', 'POST']],
            CorsService::rules($site)
        );
    }

    public function test_header_helpers_build_safe_values(): void
    {
        $this->assertSame('*', CorsService::originHeader([]));
        $this->assertSame('https://a.com, https://b.com', CorsService::originHeader(['https://a.com', 'https://b.com']));
        $this->assertSame('GET, POST, OPTIONS', CorsService::methodHeader([]));
        $this->assertSame('GET, DELETE', CorsService::methodHeader(['GET', 'DELETE']));
    }

    public function test_panel_site_cannot_be_changed(): void
    {
        $site = Site::factory()->create(['panel' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setCors');

        $service = new CorsService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->save($site, ['*'], ['GET']);
    }
}
