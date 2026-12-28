<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleRecommendationsCommandTest extends TestCase
{
    public function test_shows_related_packages(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'category' => 'tools',
            'is_active' => true,
        ]);

        ModuleMarketplace::query()->create([
            'package_name' => 'related',
            'slug' => 'related',
            'display_name' => 'Related',
            'description' => 'Related app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'category' => 'tools',
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:recommendations', ['package' => 'demo']));
    }

    public function test_fails_for_unknown_package(): void
    {
        $this->assertSame(1, Artisan::call('module:recommendations', ['package' => 'missing']));
    }
}
