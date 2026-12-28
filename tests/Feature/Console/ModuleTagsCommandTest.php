<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleTagsCommandTest extends TestCase
{
    public function test_lists_tags_with_counts(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'tags' => ['php', 'laravel'],
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:tags'));
    }

    public function test_reports_empty_when_no_tags(): void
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

        $this->assertSame(0, Artisan::call('module:tags'));
    }
}
