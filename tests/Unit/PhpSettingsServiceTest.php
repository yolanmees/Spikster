<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\PhpSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhpSettingsServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_normalize_accepts_valid_values(): void
    {
        $this->assertSame('512M', PhpSettingsService::normalize('php_memory_limit', ' 512m '));
        $this->assertSame('64M', PhpSettingsService::normalize('php_upload_max_filesize', '64M'));
        $this->assertSame('120', PhpSettingsService::normalize('php_max_execution_time', 120));
        $this->assertSame('3000', PhpSettingsService::normalize('php_max_input_vars', '3000'));
        $this->assertSame('', PhpSettingsService::normalize('php_memory_limit', null));
    }

    public function test_normalize_rejects_injection_and_bad_values(): void
    {
        $cases = [
            ['php_memory_limit', '512M; deny all;'],
            ['php_memory_limit', '$memory'],
            ['php_memory_limit', '512MB'],
            ['php_upload_max_filesize', '1; rm -rf /'],
            ['php_max_execution_time', '5'],
            ['php_max_execution_time', '10s'],
            ['php_max_input_vars', '10'],
            ['php_post_max_size', '-1M'],
        ];

        foreach ($cases as [$field, $value]) {
            try {
                PhpSettingsService::normalize($field, $value);
                $this->fail("Expected {$field} with {$value} to be rejected");
            } catch (\InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_unknown_fields_are_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        PhpSettingsService::normalizeAll(['php_admin_value' => 'x']);
    }

    public function test_save_sends_values_to_daemon_before_storing(): void
    {
        $site = Site::factory()->create([
            'php_memory_limit' => null,
            'php_upload_max_filesize' => null,
        ]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('updateSitePHPSettings')
            ->with($this->callback(fn ($arg) => $arg->getKey() === $site->getKey()), $this->callback(function (array $values): bool {
                return $values['php_memory_limit'] === '512M'
                    && $values['php_upload_max_filesize'] === '64M';
            }))
            ->willReturn(true);

        $service = new PhpSettingsService($daemon);

        $this->assertTrue($service->save($site, [
            'php_memory_limit' => '512m',
            'php_upload_max_filesize' => '64M',
        ]));
        $this->assertSame('512M', $site->fresh()->php_memory_limit);
        $this->assertSame('64M', $site->fresh()->php_upload_max_filesize);
    }

    public function test_daemon_failure_keeps_old_settings(): void
    {
        $site = Site::factory()->create(['php_memory_limit' => '256M']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('updateSitePHPSettings')->willReturn(false);

        $service = new PhpSettingsService($daemon);

        $this->assertFalse($service->save($site, ['php_memory_limit' => '512M']));
        $this->assertSame('256M', $site->fresh()->php_memory_limit);
    }

    public function test_daemon_exception_keeps_old_settings(): void
    {
        $site = Site::factory()->create(['php_memory_limit' => '256M']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('updateSitePHPSettings')
            ->willThrowException(new \RuntimeException('daemon down'));

        $service = new PhpSettingsService($daemon);

        $this->assertFalse($service->save($site, ['php_memory_limit' => '512M']));
        $this->assertSame('256M', $site->fresh()->php_memory_limit);
    }

    public function test_panel_site_cannot_be_changed(): void
    {
        $site = Site::factory()->panel()->create(['php_memory_limit' => '256M']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('updateSitePHPSettings');

        $service = new PhpSettingsService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->save($site, ['php_memory_limit' => '512M']);
    }
}
