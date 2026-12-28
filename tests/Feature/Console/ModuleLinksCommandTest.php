<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleLinksCommandTest extends TestCase
{
    public function test_shows_links_for_package(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'compatibility' => ['homepage' => 'https://example.com', 'repository' => 'https://github.com/demo/demo'],
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:links', ['package' => 'demo']));
    }

    public function test_reports_no_links_when_absent(): void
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

        $this->assertSame(0, Artisan::call('module:links', ['package' => 'demo']));
    }

    public function test_fails_for_unknown_package(): void
    {
        $this->assertSame(1, Artisan::call('module:links', ['package' => 'missing']));
    }

    public function test_lists_all_packages_when_no_argument(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'compatibility' => ['links' => ['docs' => 'https://docs.example.com']],
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:links'));
    }
}
