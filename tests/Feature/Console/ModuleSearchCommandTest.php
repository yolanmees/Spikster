<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleSearchCommandTest extends TestCase
{
    public function test_searches_catalog_by_term(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo-search',
            'slug' => 'demo-search',
            'display_name' => 'Demo Search',
            'description' => 'A searchable demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'category' => 'tools',
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:search', ['term' => 'searchable']));
    }

    public function test_filters_by_category(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo-search',
            'slug' => 'demo-search',
            'display_name' => 'Demo Search',
            'description' => 'A searchable demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'category' => 'tools',
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:search', [
            'term' => 'demo',
            '--category' => 'tools',
        ]));
    }
}
