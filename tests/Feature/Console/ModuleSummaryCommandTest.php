<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleSummaryCommandTest extends TestCase
{
    public function test_shows_summary_when_present(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'compatibility' => [
                'license' => 'MIT',
                'rating' => 4.5,
                'downloads' => 100,
                'size' => 1024,
                'php' => '8.4',
                'laravel' => '12',
            ],
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:summary', ['package' => 'demo']));
    }

    public function test_reports_unknown_fields_when_absent(): void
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

        $this->assertSame(0, Artisan::call('module:summary', ['package' => 'demo']));
    }

    public function test_fails_for_unknown_package(): void
    {
        $this->assertSame(1, Artisan::call('module:summary', ['package' => 'missing']));
    }
}
