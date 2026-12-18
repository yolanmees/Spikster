<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Dashboard\StoreAvailableUpdates;
use App\Models\Module;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class StoreAvailableUpdatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_shows_available_update(): void
    {
        Module::create([
            'alias' => 'wordpress',
            'name' => 'WordPress',
            'version' => '6.6.0',
            'is_installed' => true,
        ]);

        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'summary' => 'CMS', 'category' => 'CMS', 'version' => '6.7.0'],
                ],
            ], 200),
        ]);

        Livewire::test(StoreAvailableUpdates::class)
            ->assertSee('WordPress')
            ->assertSee('6.6.0')
            ->assertSee('6.7.0');
    }

    public function test_shows_no_updates_when_up_to_date(): void
    {
        Module::create([
            'alias' => 'wordpress',
            'name' => 'WordPress',
            'version' => '6.7.0',
            'is_installed' => true,
        ]);

        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'summary' => 'CMS', 'category' => 'CMS', 'version' => '6.7.0'],
                ],
            ], 200),
        ]);

        Livewire::test(StoreAvailableUpdates::class)
            ->assertSee('All packages are up to date');
    }

    public function test_shows_offline_banner_when_store_unreachable(): void
    {
        Http::fake([
            '*' => Http::response(null, 500),
        ]);

        Livewire::test(StoreAvailableUpdates::class)
            ->assertSee('Store offline');
    }

    public function test_falls_back_to_bundled_catalog_when_offline(): void
    {
        Http::fake([
            '*' => Http::response(null, 500),
        ]);

        Livewire::test(StoreAvailableUpdates::class)
            ->assertSee('All packages are up to date');
    }

    public function test_update_all_succeeds(): void
    {
        Module::create([
            'alias' => 'wordpress',
            'name' => 'WordPress',
            'version' => '6.6.0',
            'is_installed' => true,
        ]);

        Http::fake([
            'http://test.com/archive' => Http::response('content', 200),
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'summary' => 'CMS', 'category' => 'CMS', 'version' => '6.7.0'],
                ],
                'download_url' => 'http://test.com/archive',
                'sha256' => hash('sha256', 'content'),
            ], 200),
        ]);

        Livewire::test(StoreAvailableUpdates::class)
            ->call('updateAll')
            ->assertSee('Updated wordpress to 6.7.0');
    }

    public function test_update_all_continues_on_failure(): void
    {
        Module::create([
            'alias' => 'wordpress',
            'name' => 'WordPress',
            'version' => '6.6.0',
            'is_installed' => true,
        ]);
        Module::create([
            'alias' => 'static-php',
            'name' => 'Static PHP',
            'version' => '0.9.0',
            'is_installed' => true,
        ]);

        Http::fake([
            '*/download' => Http::response(null, 500),
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'summary' => 'CMS', 'category' => 'CMS', 'version' => '6.7.0'],
                    ['key' => 'static-php', 'display_name' => 'Static PHP', 'summary' => 'Starter', 'category' => 'Starter', 'version' => '1.0.0'],
                ],
            ], 200),
        ]);

        Livewire::test(StoreAvailableUpdates::class)
            ->call('updateAll')
            ->assertSee('wordpress')
            ->assertSee('static-php');
    }

    public function test_no_update_button_when_no_updates(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [],
            ], 200),
        ]);

        Livewire::test(StoreAvailableUpdates::class)
            ->assertDontSee('Update all');
    }

    public function test_backup_record_created_on_success(): void
    {
        Module::create([
            'alias' => 'wordpress',
            'name' => 'WordPress',
            'version' => '6.6.0',
            'is_installed' => true,
        ]);

        Http::fake([
            'http://test.com/archive' => Http::response('content', 200),
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'summary' => 'CMS', 'category' => 'CMS', 'version' => '6.7.0'],
                ],
                'download_url' => 'http://test.com/archive',
                'sha256' => hash('sha256', 'content'),
            ], 200),
        ]);

        Livewire::test(StoreAvailableUpdates::class)
            ->call('updateAll');

        $this->assertDatabaseHas('module_update_backups', [
            'package_key' => 'wordpress',
            'old_version' => '6.6.0',
            'new_version' => '6.7.0',
            'status' => 'success',
        ]);
    }

    public function test_backup_record_error_on_failure(): void
    {
        Module::create([
            'alias' => 'wordpress',
            'name' => 'WordPress',
            'version' => '6.6.0',
            'is_installed' => true,
        ]);

        Http::fake([
            '*/download' => Http::response(null, 500),
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'summary' => 'CMS', 'category' => 'CMS', 'version' => '6.7.0'],
                ],
            ], 200),
        ]);

        Livewire::test(StoreAvailableUpdates::class)
            ->call('updateAll');

        $this->assertDatabaseHas('module_update_backups', [
            'package_key' => 'wordpress',
            'status' => 'error',
        ]);
    }
}
