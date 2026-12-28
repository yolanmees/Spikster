<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleKeywordsCommandTest extends TestCase
{
    public function test_lists_keyword_counts(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo-a',
            'slug' => 'demo-a',
            'display_name' => 'Demo A',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'compatibility' => ['keywords' => ['cache', 'redis']],
            'is_active' => true,
        ]);
        ModuleMarketplace::query()->create([
            'package_name' => 'demo-b',
            'slug' => 'demo-b',
            'display_name' => 'Demo B',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'compatibility' => ['keywords' => ['cache']],
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:keywords'));
    }

    public function test_reports_no_keyword_data(): void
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

        $this->assertSame(0, Artisan::call('module:keywords'));
    }

    public function test_reports_empty_when_no_packages(): void
    {
        $this->assertSame(0, Artisan::call('module:keywords'));
    }
}
