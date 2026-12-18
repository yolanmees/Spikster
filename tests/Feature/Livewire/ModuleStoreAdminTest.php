<?php

namespace Tests\Feature\Livewire;

use App\Livewire\ModuleStore;
use App\Livewire\ModuleStoreAdmin;
use App\Models\ModuleMarketplace;
use App\Models\StoreSearchSynonym;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;
use Tests\TestCase;

class ModuleStoreAdminTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
    }

    private function package(): ModuleMarketplace
    {
        return ModuleMarketplace::query()->create([
            'package_name' => 'notes',
            'display_name' => 'Notes',
            'slug' => 'notes',
            'description' => 'Simple notes for your team.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'price' => 0,
            'license_type' => 'free',
            'is_active' => true,
            'is_featured' => false,
            'is_verified' => false,
        ]);
    }

    public function test_admin_page_loads(): void
    {
        $this->package();

        $this->get(route('modules.store.admin'))
            ->assertOk()
            ->assertSee('App Store Admin')
            ->assertSee('Notes');
    }

    public function test_toggle_active_hides_package_from_store(): void
    {
        $package = $this->package();

        Livewire::test(ModuleStoreAdmin::class)
            ->call('toggleActive', $package->id)
            ->assertSee('Inactive');

        $this->assertFalse($package->fresh()->is_active);

        Livewire::test(ModuleStore::class)
            ->assertDontSee('Notes');
    }

    public function test_add_and_remove_tags(): void
    {
        $package = $this->package();
        $package->update(['tags' => ['notes']]);

        Livewire::test(ModuleStoreAdmin::class)
            ->set('tagDrafts.'.$package->id, ' Team ')
            ->call('addTag', $package->id)
            ->assertSee('team');

        $this->assertSame(['notes', 'team'], $package->fresh()->tags);

        Livewire::test(ModuleStoreAdmin::class)
            ->call('removeTag', $package->id, 'notes');

        $this->assertSame(['team'], $package->fresh()->tags);
    }

    public function test_set_category(): void
    {
        $package = $this->package();

        Livewire::test(ModuleStoreAdmin::class)
            ->set('categoryDrafts.'.$package->id, ' Notes ')
            ->call('setCategory', $package->id)
            ->assertSee('notes');

        $this->assertSame('notes', $package->fresh()->category);
    }

    public function test_create_package(): void
    {
        Livewire::test(ModuleStoreAdmin::class)
            ->set('newPackage', [
                'package_name' => 'fresh-app',
                'display_name' => 'Fresh App',
                'description' => 'A fresh app.',
                'author' => 'Spikster',
                'version' => '1.0.0',
                'category' => 'productivity',
                'license_type' => 'free',
            ])
            ->call('createPackage')
            ->assertSee('Fresh App');

        $this->assertDatabaseHas('module_marketplace', [
            'package_name' => 'fresh-app',
            'slug' => 'fresh-app',
            'category' => 'productivity',
            'is_active' => true,
        ]);
    }

    public function test_create_package_rejects_duplicate_name(): void
    {
        $this->package();

        Livewire::test(ModuleStoreAdmin::class)
            ->set('newPackage.package_name', 'notes')
            ->set('newPackage.display_name', 'Copy')
            ->set('newPackage.description', 'Copy app.')
            ->set('newPackage.author', 'Spikster')
            ->set('newPackage.version', '1.0.0')
            ->call('createPackage')
            ->assertHasErrors(['newPackage.package_name']);
    }

    public function test_edit_package(): void
    {
        $package = $this->package();

        Livewire::test(ModuleStoreAdmin::class)
            ->call('startEdit', $package->id)
            ->set('editPackage.display_name', 'Renamed Notes')
            ->set('editPackage.version', '2.0.0')
            ->call('saveEdit')
            ->assertSee('Renamed Notes');

        $this->assertSame('Renamed Notes', $package->fresh()->display_name);
        $this->assertSame('2.0.0', $package->fresh()->version);
    }

    public function test_edit_links_and_screenshots(): void
    {
        $package = $this->package();

        Livewire::test(ModuleStoreAdmin::class)
            ->call('startEdit', $package->id)
            ->set('editPackage.repository_url', 'https://example.com/source')
            ->set('editPackage.demo_url', 'https://example.com/demo')
            ->set('screenshotDraft', 'https://example.com/shot.png')
            ->call('addScreenshot')
            ->call('saveEdit');

        $fresh = $package->fresh();
        $this->assertSame('https://example.com/source', $fresh->repository_url);
        $this->assertSame('https://example.com/demo', $fresh->demo_url);
        $this->assertSame(['https://example.com/shot.png'], $fresh->screenshots);

        Livewire::test(ModuleStoreAdmin::class)
            ->call('startEdit', $package->id)
            ->call('removeScreenshot', 'https://example.com/shot.png');

        $this->assertSame([], $package->fresh()->screenshots);
    }

    public function test_add_and_delete_synonym(): void
    {
        Livewire::test(ModuleStoreAdmin::class)
            ->set('synonymTerm', ' Billing ')
            ->set('synonymValue', 'Invoices')
            ->call('addSynonym')
            ->assertSee('billing → invoices');

        $saved = StoreSearchSynonym::query()->first();
        $this->assertSame('billing', $saved->term);
        $this->assertSame('invoices', $saved->synonym);

        Livewire::test(ModuleStoreAdmin::class)
            ->call('deleteSynonym', $saved->id);

        $this->assertDatabaseMissing('store_search_synonyms', ['term' => 'billing']);
    }

    public function test_shows_package_counts_per_category(): void
    {
        $this->package()->update(['category' => 'productivity']);
        ModuleMarketplace::query()->create([
            'package_name' => 'task-app',
            'display_name' => 'Task App',
            'slug' => 'task-app',
            'description' => 'Track tasks.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'license_type' => 'free',
            'category' => 'productivity',
        ]);
        ModuleMarketplace::query()->create([
            'package_name' => 'shop-app',
            'display_name' => 'Shop App',
            'slug' => 'shop-app',
            'description' => 'Run a shop.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'license_type' => 'free',
            'category' => 'commerce',
        ]);

        Livewire::test(ModuleStoreAdmin::class)
            ->assertSee('Packages per category')
            ->assertSee('Productivity (2)')
            ->assertSee('Commerce (1)');
    }

    public function test_shows_package_counts_per_licence(): void
    {
        $this->package();
        ModuleMarketplace::query()->create([
            'package_name' => 'pro-app',
            'display_name' => 'Pro App',
            'slug' => 'pro-app',
            'description' => 'Pro features.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'license_type' => 'paid',
            'price' => 19,
        ]);

        Livewire::test(ModuleStoreAdmin::class)
            ->assertSee('Packages per licence')
            ->assertSee('Free (1)')
            ->assertSee('Paid (1)');
    }

    public function test_shows_package_counts_per_status(): void
    {
        $this->package();
        ModuleMarketplace::query()->create([
            'package_name' => 'hidden-app',
            'display_name' => 'Hidden App',
            'slug' => 'hidden-app',
            'description' => 'Not active.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'license_type' => 'free',
            'is_active' => false,
        ]);

        Livewire::test(ModuleStoreAdmin::class)
            ->assertSee('Packages per status')
            ->assertSee('Active (1)')
            ->assertSee('Inactive (1)');
    }

    public function test_shows_package_counts_per_author(): void
    {
        $this->package();
        ModuleMarketplace::query()->create([
            'package_name' => 'other-app',
            'display_name' => 'Other App',
            'slug' => 'other-app',
            'description' => 'Another app.',
            'author' => 'Other Maker',
            'version' => '1.0.0',
            'license_type' => 'free',
        ]);
        ModuleMarketplace::query()->create([
            'package_name' => 'second-app',
            'display_name' => 'Second App',
            'slug' => 'second-app',
            'description' => 'Second app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'license_type' => 'free',
        ]);

        Livewire::test(ModuleStoreAdmin::class)
            ->assertSee('Packages per author')
            ->assertSee('Spikster (2)')
            ->assertSee('Other Maker (1)');
    }

    public function test_shows_top_downloads(): void
    {
        $this->package()->update(['downloads' => 10]);
        ModuleMarketplace::query()->create([
            'package_name' => 'quiet-app',
            'display_name' => 'Quiet App',
            'slug' => 'quiet-app',
            'description' => 'Barely used.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'license_type' => 'free',
            'downloads' => 2,
        ]);

        Livewire::test(ModuleStoreAdmin::class)
            ->assertSee('Top downloads')
            ->assertSeeInOrder(['Notes (10)', 'Quiet App (2)']);
    }

    public function test_shows_download_totals_per_category(): void
    {
        $this->package()->update(['category' => 'productivity', 'downloads' => 10]);
        ModuleMarketplace::query()->create([
            'package_name' => 'task-app',
            'display_name' => 'Task App',
            'slug' => 'task-app',
            'description' => 'Track tasks.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'license_type' => 'free',
            'category' => 'productivity',
            'downloads' => 5,
        ]);

        Livewire::test(ModuleStoreAdmin::class)
            ->assertSee('Productivity (2) · 15 downloads');
    }

    public function test_shows_average_rating_per_category(): void
    {
        $this->package()->update(['category' => 'productivity', 'rating' => 5, 'rating_count' => 1]);
        ModuleMarketplace::query()->create([
            'package_name' => 'task-app',
            'display_name' => 'Task App',
            'slug' => 'task-app',
            'description' => 'Track tasks.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'license_type' => 'free',
            'category' => 'productivity',
            'rating' => 4,
            'rating_count' => 1,
        ]);

        Livewire::test(ModuleStoreAdmin::class)
            ->assertSee('Productivity (2) · 0 downloads · 4.5 avg rating (2 ratings)');
    }

    public function test_shows_average_rating_per_licence(): void
    {
        $this->package()->update(['rating' => 5, 'rating_count' => 1]);
        ModuleMarketplace::query()->create([
            'package_name' => 'pro-app',
            'display_name' => 'Pro App',
            'slug' => 'pro-app',
            'description' => 'Pro features.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'license_type' => 'paid',
            'price' => 19,
            'rating' => 3,
            'rating_count' => 1,
        ]);

        Livewire::test(ModuleStoreAdmin::class)
            ->assertSee('Free (1) · 5 avg rating (1 rating)')
            ->assertSee('Paid (1) · 3 avg rating (1 rating)');
    }

    public function test_shows_average_rating_per_author(): void
    {
        $this->package()->update(['rating' => 5, 'rating_count' => 1]);
        ModuleMarketplace::query()->create([
            'package_name' => 'other-app',
            'display_name' => 'Other App',
            'slug' => 'other-app',
            'description' => 'Another app.',
            'author' => 'Other Maker',
            'version' => '1.0.0',
            'license_type' => 'free',
            'rating' => 3,
            'rating_count' => 1,
        ]);

        Livewire::test(ModuleStoreAdmin::class)
            ->assertSee('Spikster (1) · 5 avg rating')
            ->assertSee('Other Maker (1) · 3 avg rating');
    }

    public function test_toggle_featured_puts_package_in_featured_section(): void
    {
        $package = $this->package();

        Livewire::test(ModuleStoreAdmin::class)
            ->call('toggleFeatured', $package->id)
            ->assertSee('Featured');

        $this->assertTrue($package->fresh()->is_featured);

        Livewire::test(ModuleStore::class)
            ->assertSee('Featured apps')
            ->assertSee('Notes');
    }
}
