<?php

namespace Tests\Unit;

use App\Services\BuildSettingsService;
use InvalidArgumentException;
use Tests\TestCase;

class BuildSettingsServiceTest extends TestCase
{
    public function test_accepts_a_short_command_and_a_relative_directory(): void
    {
        $settings = BuildSettingsService::normalizeAll([
            'build_command' => ' npm run build ',
            'publish_dir' => ' dist ',
        ]);

        $this->assertSame('npm run build', $settings['build_command']);
        $this->assertSame('dist', $settings['publish_dir']);
    }

    public function test_empty_values_become_null(): void
    {
        $settings = BuildSettingsService::normalizeAll([
            'build_command' => '',
            'publish_dir' => null,
        ]);

        $this->assertNull($settings['build_command']);
        $this->assertNull($settings['publish_dir']);
    }

    public function test_rejects_chained_commands(): void
    {
        $this->expectException(InvalidArgumentException::class);

        BuildSettingsService::normalizeCommand('npm install && npm run build');
    }

    public function test_rejects_absolute_and_traversing_directories(): void
    {
        foreach (['/etc', '../etc', 'dist/../etc', 'dist;rm'] as $dir) {
            try {
                BuildSettingsService::normalizeDir($dir);
                $this->fail("Expected {$dir} to be rejected");
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_rejects_commands_that_are_too_long(): void
    {
        $this->expectException(InvalidArgumentException::class);

        BuildSettingsService::normalizeCommand(str_repeat('a', 501));
    }
}
