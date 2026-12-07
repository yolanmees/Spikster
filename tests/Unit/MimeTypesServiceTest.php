<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\MimeTypesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MimeTypesServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_normalize_trims_extensions_and_types(): void
    {
        $this->assertSame(
            [['extension' => 'wasm', 'type' => 'application/wasm']],
            MimeTypesService::normalize([['extension' => '  wasm  ', 'type' => ' application/wasm ']])
        );
        $this->assertSame([], MimeTypesService::normalize([]));
    }

    public function test_normalize_rejects_invalid_extensions(): void
    {
        foreach (['', 'wa sm', 'wa;sm', '$wasm', 'wa/sm'] as $extension) {
            try {
                MimeTypesService::normalize([['extension' => $extension, 'type' => 'application/wasm']]);
                $this->fail("Extension {$extension} should be rejected");
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('Invalid extension', $e->getMessage());
            }
        }
    }

    public function test_normalize_rejects_invalid_mime_types(): void
    {
        foreach (['', "foo\nbar", 'text/plain; add_header X y;', '$proxy_add_x_forwarded_for'] as $type) {
            try {
                MimeTypesService::normalize([['extension' => 'wasm', 'type' => $type]]);
                $this->fail("MIME type {$type} should be rejected");
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('Invalid MIME type', $e->getMessage());
            }
        }
    }

    public function test_normalize_rejects_duplicate_extensions_case_insensitive(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        MimeTypesService::normalize([
            ['extension' => 'wasm', 'type' => 'application/wasm'],
            ['extension' => 'WASM', 'type' => 'text/plain'],
        ]);
    }

    public function test_normalize_rejects_too_many_mime_types(): void
    {
        $rules = [];
        for ($i = 0; $i <= MimeTypesService::MAX_TYPES; $i++) {
            $rules[] = ['extension' => 'ext'.$i, 'type' => 'text/plain'];
        }

        $this->expectException(\InvalidArgumentException::class);
        MimeTypesService::normalize($rules);
    }

    public function test_saving_mime_types_calls_daemon_and_stores_state(): void
    {
        $site = Site::factory()->create(['mime_types' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setMimeTypes')
            ->with($site->username, [['extension' => 'wasm', 'type' => 'application/wasm']])
            ->willReturn(true);

        $service = new MimeTypesService($daemon);

        $this->assertTrue($service->save($site, [['extension' => 'wasm', 'type' => 'application/wasm']]));
        $this->assertSame(
            [['extension' => 'wasm', 'type' => 'application/wasm']],
            $site->fresh()->mime_types
        );
    }

    public function test_clearing_mime_types_sends_an_empty_list(): void
    {
        $site = Site::factory()->create(['mime_types' => [['extension' => 'wasm', 'type' => 'application/wasm']]]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setMimeTypes')
            ->with($site->username, [])
            ->willReturn(true);

        $service = new MimeTypesService($daemon);

        $this->assertTrue($service->save($site, []));
        $this->assertSame([], $site->fresh()->mime_types);
    }

    public function test_daemon_failure_keeps_old_state(): void
    {
        $site = Site::factory()->create(['mime_types' => [['extension' => 'wasm', 'type' => 'application/wasm']]]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setMimeTypes')->willReturn(false);

        $service = new MimeTypesService($daemon);

        $this->assertFalse($service->save($site, [['extension' => 'avif', 'type' => 'image/avif']]));
        $this->assertSame([['extension' => 'wasm', 'type' => 'application/wasm']], $site->fresh()->mime_types);
    }

    public function test_daemon_exception_keeps_old_state(): void
    {
        $site = Site::factory()->create(['mime_types' => [['extension' => 'wasm', 'type' => 'application/wasm']]]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setMimeTypes')->willThrowException(new \RuntimeException('daemon down'));

        $service = new MimeTypesService($daemon);

        $this->assertFalse($service->save($site, [['extension' => 'avif', 'type' => 'image/avif']]));
        $this->assertSame([['extension' => 'wasm', 'type' => 'application/wasm']], $site->fresh()->mime_types);
    }

    public function test_rules_ignore_broken_stored_entries(): void
    {
        $site = Site::factory()->create(['mime_types' => [
            ['extension' => 'wasm', 'type' => 'application/wasm'],
            ['extension' => 'wasm', 'type' => 'text/plain'],
            ['extension' => 'wa sm', 'type' => 'text/plain'],
            ['extension' => 'wasm2', 'type' => '$proxy_add_x_forwarded_for'],
            'broken',
        ]]);

        $this->assertSame(
            [['extension' => 'wasm', 'type' => 'application/wasm']],
            MimeTypesService::rules($site)
        );
    }

    public function test_panel_site_cannot_be_changed(): void
    {
        $site = Site::factory()->create(['panel' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setMimeTypes');

        $service = new MimeTypesService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->save($site, [['extension' => 'wasm', 'type' => 'application/wasm']]);
    }
}
