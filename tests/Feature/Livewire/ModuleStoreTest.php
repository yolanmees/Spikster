<?php

namespace Tests\Feature\Livewire;

use App\Livewire\ModuleStore;
use App\Models\Module;
use App\Models\ModuleMarketplace;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;
use Tests\TestCase;

class ModuleStoreTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function package(array $attributes): ModuleMarketplace
    {
        return ModuleMarketplace::query()->create(array_merge([
            'package_name' => 'notes',
            'display_name' => 'Notes',
            'slug' => 'notes',
            'description' => 'Simple notes for your team.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'price' => 0,
            'license_type' => 'free',
            'is_active' => true,
        ], $attributes));
    }

    public function test_lists_active_packages_only(): void
    {
        $this->package([]);
        $this->package([
            'package_name' => 'hidden-app',
            'display_name' => 'Hidden App',
            'slug' => 'hidden-app',
            'is_active' => false,
        ]);

        Livewire::test(ModuleStore::class)
            ->assertSee('Notes')
            ->assertSee('notes · v1.0.0')
            ->assertDontSee('Hidden App');
    }

    public function test_marks_installed_packages(): void
    {
        $this->package([]);

        Module::query()->create([
            'name' => 'Notes',
            'alias' => 'notes',
            'version' => '1.0.0',
            'is_installed' => true,
        ]);

        Livewire::test(ModuleStore::class)
            ->assertSee('Installed');
    }

    public function test_filters_by_license_type(): void
    {
        $this->package([]);
        $this->package([
            'package_name' => 'pro-app',
            'display_name' => 'Pro App',
            'slug' => 'pro-app',
            'price' => 19,
            'license_type' => 'paid',
        ]);

        Livewire::test(ModuleStore::class)
            ->set('licenseType', 'paid')
            ->assertSee('Pro App')
            ->assertSee('€19.00')
            ->assertDontSee('>Notes<');
    }

    public function test_shows_dashboard_sections(): void
    {
        $this->package([
            'downloads' => 50,
            'rating' => 4.5,
            'rating_count' => 10,
            'is_verified' => true,
        ]);
        $this->package([
            'package_name' => 'new-app',
            'display_name' => 'New App',
            'slug' => 'new-app',
            'downloads' => 1,
        ]);

        Livewire::test(ModuleStore::class)
            ->assertSee('Featured apps')
            ->assertSee('Popular apps')
            ->assertSee('Top rated apps')
            ->assertSee('Recently added')
            ->assertSee('Recently updated')
            ->assertSee('Free apps in the spotlight')
            ->assertSee('Verified developers')
            ->assertSee('Spikster');
    }

    public function test_shows_package_detail_page(): void
    {
        $this->package([
            'minimum_core_version' => '2.0.0',
            'tags' => ['notes', 'team'],
            'documentation_url' => 'https://example.com/docs',
        ]);

        $this->get(route('modules.store.show', 'notes'))
            ->assertOk()
            ->assertSee('Simple notes for your team.')
            ->assertSee('2.0.0')
            ->assertSee('Documentation')
            ->assertSee('team');
    }

    public function test_package_detail_page_404_for_inactive_package(): void
    {
        $this->package(['is_active' => false]);

        $this->get(route('modules.store.show', 'notes'))->assertNotFound();
    }

    public function test_searches_by_name_and_description(): void
    {
        $this->package([]);
        $this->package([
            'package_name' => 'invoicer',
            'display_name' => 'Invoicer',
            'slug' => 'invoicer',
            'description' => 'Send bills to clients.',
        ]);

        Livewire::test(ModuleStore::class)
            ->set('search', 'bills')
            ->assertSee('Invoicer')
            ->assertDontSee('>Notes<');
    }
}
