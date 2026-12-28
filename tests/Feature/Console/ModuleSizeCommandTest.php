<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleSizeCommandTest extends TestCase
{
    public function test_lists_sizes_sorted(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'small',
            'slug' => 'small',
            'display_name' => 'Small',
            'description' => 'Small app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'compatibility' => ['size' => 100],
            'is_active' => true,
        ]);
        ModuleMarketplace::query()->create([
            'package_name' => 'big',
            'slug' => 'big',
            'display_name' => 'Big',
            'description' => 'Big app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'compatibility' => ['size' => 500],
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:size'));
    }

    public function test_shows_single_package_size(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'compatibility' => ['size' => 123],
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:size', ['package' => 'demo']));
    }

    public function test_reports_no_size_for_single_package(): void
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

        $this->assertSame(0, Artisan::call('module:size', ['package' => 'demo']));
    }

    public function test_fails_for_unknown_package(): void
    {
        $this->assertSame(1, Artisan::call('module:size', ['package' => 'missing']));
    }
}
