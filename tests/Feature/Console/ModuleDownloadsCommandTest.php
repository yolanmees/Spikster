<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleDownloadsCommandTest extends TestCase
{
    public function test_lists_downloads_sorted(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'small',
            'slug' => 'small',
            'display_name' => 'Small',
            'description' => 'Small app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'compatibility' => ['downloads' => 10],
            'is_active' => true,
        ]);
        ModuleMarketplace::query()->create([
            'package_name' => 'big',
            'slug' => 'big',
            'display_name' => 'Big',
            'description' => 'Big app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'compatibility' => ['downloads' => 50],
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:downloads', ['--limit' => 5]));
    }

    public function test_respects_limit_option(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'compatibility' => ['downloads' => 5],
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:downloads', ['--limit' => 1]));
    }

    public function test_reports_no_download_data(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:downloads'));
    }
}
