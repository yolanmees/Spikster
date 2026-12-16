<?php

namespace Tests\Feature\Livewire;

use App\Livewire\ModuleStore;
use App\Models\Module;
use App\Models\ModuleMarketplace;
use App\Models\StoreSavedFilter;
use App\Models\StoreSearchHistory;
use App\Models\StoreSearchSynonym;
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

    public function test_filters_by_author_tag_and_rating(): void
    {
        $this->package([
            'tags' => ['notes'],
            'rating' => 5,
            'rating_count' => 3,
        ]);
        $this->package([
            'package_name' => 'other-app',
            'display_name' => 'Other App',
            'slug' => 'other-app',
            'author' => 'Someone Else',
            'tags' => ['shop'],
            'rating' => 2,
            'rating_count' => 1,
        ]);

        Livewire::test(ModuleStore::class)
            ->set('author', 'Spikster')
            ->assertSee('Notes')
            ->assertDontSee('Other App');

        Livewire::test(ModuleStore::class)
            ->set('tag', 'shop')
            ->assertSee('Other App')
            ->assertDontSee('Notes');

        Livewire::test(ModuleStore::class)
            ->set('minRating', 4.5)
            ->assertSee('Notes')
            ->assertDontSee('Other App');
    }

    public function test_filters_by_category(): void
    {
        $this->package(['category' => 'productivity']);
        $this->package([
            'package_name' => 'shop-app',
            'display_name' => 'Shop App',
            'slug' => 'shop-app',
            'category' => 'commerce',
        ]);

        Livewire::test(ModuleStore::class)
            ->set('category', 'commerce')
            ->assertSee('Shop App')
            ->assertDontSee('Notes');
    }

    public function test_sorts_by_downloads(): void
    {
        $this->package(['package_name' => 'aaa-app', 'display_name' => 'AAA App', 'slug' => 'aaa-app', 'downloads' => 1]);
        $this->package(['package_name' => 'zzz-app', 'display_name' => 'ZZZ App', 'slug' => 'zzz-app', 'downloads' => 99]);

        Livewire::test(ModuleStore::class)
            ->set('sort', 'downloads')
            ->assertSeeInOrder(['ZZZ App', 'AAA App']);
    }

    public function test_compares_packages_side_by_side(): void
    {
        $this->package(['downloads' => 10]);
        $this->package([
            'package_name' => 'invoicer',
            'display_name' => 'Invoicer',
            'slug' => 'invoicer',
            'downloads' => 25,
            'version' => '2.1.0',
        ]);

        $this->get(route('modules.store.compare', ['packages' => 'notes,invoicer,unknown-app']))
            ->assertOk()
            ->assertSee('Compare apps')
            ->assertSee('2.1.0')
            ->assertSeeInOrder(['Notes', 'Invoicer'])
            ->assertDontSee('unknown-app');
    }

    public function test_shows_available_updates_for_installed_modules(): void
    {
        $this->package(['version' => '1.2.0']);
        $this->package([
            'package_name' => 'current-app',
            'display_name' => 'Current App',
            'slug' => 'current-app',
            'version' => '1.0.0',
        ]);

        Module::query()->create([
            'name' => 'Notes',
            'alias' => 'notes',
            'version' => '1.0.0',
            'is_installed' => true,
        ]);
        Module::query()->create([
            'name' => 'Current App',
            'alias' => 'current-app',
            'version' => '1.0.0',
            'is_installed' => true,
        ]);

        Livewire::test(ModuleStore::class)
            ->assertSee('Updates available')
            ->assertSee('v1.2.0')
            ->assertDontSee('Current App v1.0.0');
    }

    public function test_remembers_and_clears_search_history(): void
    {
        $this->package([]);

        Livewire::test(ModuleStore::class)
            ->set('search', 'notes')
            ->assertSee('Notes');

        $this->assertDatabaseHas('store_search_history', ['query' => 'notes']);

        Livewire::test(ModuleStore::class)
            ->assertSee('Recent searches:')
            ->call('clearSearchHistory');

        $this->assertDatabaseMissing('store_search_history', ['query' => 'notes']);
    }

    public function test_save_apply_and_delete_saved_filters(): void
    {
        $this->package(['category' => 'productivity']);
        $this->package([
            'package_name' => 'shop-app',
            'display_name' => 'Shop App',
            'slug' => 'shop-app',
            'category' => 'commerce',
        ]);

        $component = Livewire::test(ModuleStore::class)
            ->set('category', 'commerce')
            ->set('filterName', 'My shop filter')
            ->call('saveFilters')
            ->assertSee('My shop filter');

        $savedId = StoreSavedFilter::query()->first()->id;

        $component->call('resetFilters')
            ->assertSet('category', '');

        $component->call('applySavedFilter', $savedId)
            ->assertSet('category', 'commerce')
            ->assertSee('Shop App')
            ->assertDontSee('Notes');

        $component->call('deleteSavedFilter', $savedId);

        $this->assertDatabaseMissing('store_saved_filters', ['name' => 'My shop filter']);
    }

    public function test_shows_popular_searches_from_history(): void
    {
        $this->package([]);

        StoreSearchHistory::query()->create(['user_id' => auth()->id(), 'query' => 'notes']);
        StoreSearchHistory::query()->create(['user_id' => auth()->id(), 'query' => 'notes']);
        StoreSearchHistory::query()->create(['user_id' => auth()->id(), 'query' => 'billing']);

        Livewire::test(ModuleStore::class)
            ->assertSee('Popular searches:')
            ->assertSeeInOrder(['notes (2)', 'billing (1)']);
    }

    public function test_filters_to_installed_only(): void
    {
        $this->package([]);
        $this->package([
            'package_name' => 'cloud-app',
            'display_name' => 'Cloud App',
            'slug' => 'cloud-app',
        ]);

        Module::query()->create([
            'name' => 'Notes',
            'alias' => 'notes',
            'version' => '1.0.0',
            'is_installed' => true,
        ]);

        Livewire::test(ModuleStore::class)
            ->set('installedOnly', true)
            ->assertSee('Notes')
            ->assertDontSee('Cloud App');
    }

    public function test_switches_between_grid_and_list_view(): void
    {
        $this->package([]);

        Livewire::test(ModuleStore::class)
            ->assertSee('md:grid-cols-2')
            ->set('viewMode', 'list')
            ->assertSee('space-y-4')
            ->assertSee('Notes');
    }

    public function test_searches_by_tag_and_author(): void
    {
        $this->package(['tags' => ['teamwork']]);
        $this->package([
            'package_name' => 'solo-app',
            'display_name' => 'Solo App',
            'slug' => 'solo-app',
            'author' => 'Another Maker',
            'tags' => ['personal'],
        ]);

        Livewire::test(ModuleStore::class)
            ->set('search', 'teamwork')
            ->assertSee('Notes')
            ->assertDontSee('Solo App');

        Livewire::test(ModuleStore::class)
            ->set('search', 'Another')
            ->assertSee('Solo App')
            ->assertDontSee('Notes');
    }

    public function test_suggests_correction_for_misspelled_search(): void
    {
        $this->package([]);

        Livewire::test(ModuleStore::class)
            ->set('search', 'notez')
            ->assertSee('No packages match your search.')
            ->assertSee('Did you mean')
            ->assertSee('Notes');
    }

    public function test_search_uses_synonyms(): void
    {
        $this->package(['description' => 'Send invoices to clients.']);

        StoreSearchSynonym::query()->create(['term' => 'billing', 'synonym' => 'invoices']);

        Livewire::test(ModuleStore::class)
            ->set('search', 'billing')
            ->assertSee('Notes');
    }

    public function test_searches_by_technology_in_compatibility(): void
    {
        $this->package([
            'description' => 'Plain notes tool.',
            'compatibility' => ['php' => '8.4', 'database' => 'mysql'],
        ]);

        Livewire::test(ModuleStore::class)
            ->set('search', 'mysql')
            ->assertSee('Notes');
    }

    public function test_filters_by_php_version_and_database(): void
    {
        $this->package(['compatibility' => ['php' => '8.3', 'database' => 'sqlite']]);
        $this->package([
            'package_name' => 'modern-app',
            'display_name' => 'Modern App',
            'slug' => 'modern-app',
            'compatibility' => ['php' => '8.4', 'database' => 'mysql'],
        ]);

        Livewire::test(ModuleStore::class)
            ->set('phpVersion', '8.4')
            ->assertSee('Modern App')
            ->assertDontSee('Notes');

        Livewire::test(ModuleStore::class)
            ->set('database', 'sqlite')
            ->assertSee('Notes')
            ->assertDontSee('Modern App');
    }

    public function test_filters_to_packages_compatible_with_this_server(): void
    {
        $this->package(['minimum_core_version' => '1.0.0', 'compatibility' => ['php' => '8.0']]);
        $this->package([
            'package_name' => 'future-app',
            'display_name' => 'Future App',
            'slug' => 'future-app',
            'minimum_core_version' => '99.0.0',
        ]);
        $this->package([
            'package_name' => 'hungry-app',
            'display_name' => 'Hungry App',
            'slug' => 'hungry-app',
            'compatibility' => ['php' => '99.0'],
        ]);

        Livewire::test(ModuleStore::class)
            ->set('compatibleOnly', true)
            ->assertSee('Notes')
            ->assertDontSee('Future App')
            ->assertDontSee('Hungry App');
    }

    public function test_filters_by_disk_and_memory_requirements(): void
    {
        $this->package(['compatibility' => ['disk' => '1G', 'memory' => '256M']]);
        $this->package([
            'package_name' => 'big-app',
            'display_name' => 'Big App',
            'slug' => 'big-app',
            'compatibility' => ['storage' => '10G', 'ram' => '2G'],
        ]);

        Livewire::test(ModuleStore::class)
            ->set('disk', '10G')
            ->assertSee('Big App')
            ->assertDontSee('Notes');

        Livewire::test(ModuleStore::class)
            ->set('memory', '256M')
            ->assertSee('Notes')
            ->assertDontSee('Big App');
    }

    public function test_filters_by_supported_language(): void
    {
        $this->package(['compatibility' => ['languages' => ['en', 'nl']]]);
        $this->package([
            'package_name' => 'english-app',
            'display_name' => 'English App',
            'slug' => 'english-app',
            'compatibility' => ['language' => 'en'],
        ]);

        Livewire::test(ModuleStore::class)
            ->set('language', 'nl')
            ->assertSee('Notes')
            ->assertDontSee('English App');
    }

    public function test_filters_by_operating_system_and_architecture(): void
    {
        $this->package(['compatibility' => ['os' => 'ubuntu', 'arch' => 'arm64']]);
        $this->package([
            'package_name' => 'server-app',
            'display_name' => 'Server App',
            'slug' => 'server-app',
            'compatibility' => ['operating_system' => 'debian', 'architecture' => 'amd64'],
        ]);

        Livewire::test(ModuleStore::class)
            ->set('operatingSystem', 'debian')
            ->assertSee('Server App')
            ->assertDontSee('Notes');

        Livewire::test(ModuleStore::class)
            ->set('architecture', 'arm64')
            ->assertSee('Notes')
            ->assertDontSee('Server App');
    }

    public function test_filters_by_programming_language(): void
    {
        $this->package(['compatibility' => ['programming_language' => 'php']]);
        $this->package([
            'package_name' => 'go-app',
            'display_name' => 'Go App',
            'slug' => 'go-app',
            'compatibility' => ['lang' => 'go'],
        ]);

        Livewire::test(ModuleStore::class)
            ->set('programmingLanguage', 'go')
            ->assertSee('Go App')
            ->assertDontSee('Notes');
    }

    public function test_filters_to_packages_fitting_this_hosting_package(): void
    {
        $this->package(['compatibility' => ['php' => '8.0', 'database' => 'sqlite']]);
        $this->package([
            'package_name' => 'mysql-app',
            'display_name' => 'Mysql App',
            'slug' => 'mysql-app',
            'compatibility' => ['php' => '8.0', 'database' => 'mysql'],
        ]);

        Livewire::test(ModuleStore::class)
            ->set('hostingPackageOnly', true)
            ->assertSee('Notes')
            ->assertDontSee('Mysql App');
    }

    public function test_shows_auto_updates_badge_and_filter(): void
    {
        $this->package(['compatibility' => ['auto_updates' => true]]);
        $this->package([
            'package_name' => 'manual-app',
            'display_name' => 'Manual App',
            'slug' => 'manual-app',
            'compatibility' => ['auto_update' => false],
        ]);

        Livewire::test(ModuleStore::class)
            ->assertSee('Auto updates')
            ->set('autoUpdatesOnly', true)
            ->assertSee('Notes')
            ->assertDontSee('Manual App');
    }

    public function test_shows_backup_and_staging_badges_and_filters(): void
    {
        $this->package(['compatibility' => ['auto_backups' => true, 'staging' => true]]);
        $this->package([
            'package_name' => 'plain-app',
            'display_name' => 'Plain App',
            'slug' => 'plain-app',
            'compatibility' => ['backups' => false, 'staging_support' => false],
        ]);

        Livewire::test(ModuleStore::class)
            ->assertSee('Auto backups')
            ->assertSee('Staging')
            ->set('autoBackupsOnly', true)
            ->assertSee('Notes')
            ->assertDontSee('Plain App');

        Livewire::test(ModuleStore::class)
            ->set('stagingOnly', true)
            ->assertSee('Notes')
            ->assertDontSee('Plain App');
    }

    public function test_shows_install_method_badge_and_filter(): void
    {
        $this->package(['compatibility' => ['install_method' => 'one-click']]);
        $this->package([
            'package_name' => 'docker-app',
            'display_name' => 'Docker App',
            'slug' => 'docker-app',
            'compatibility' => ['installation_method' => ['docker']],
        ]);

        Livewire::test(ModuleStore::class)
            ->assertSee('One click')
            ->set('installMethod', 'docker')
            ->assertSee('Docker App')
            ->assertDontSee('Notes');
    }

    public function test_shows_maintenance_status_badge_and_filter(): void
    {
        $this->package(['compatibility' => ['maintenance_status' => 'active']]);
        $this->package([
            'package_name' => 'old-app',
            'display_name' => 'Old App',
            'slug' => 'old-app',
            'compatibility' => ['support_status' => 'deprecated'],
        ]);

        Livewire::test(ModuleStore::class)
            ->assertSee('Active')
            ->set('maintenanceStatus', 'deprecated')
            ->assertSee('Old App')
            ->assertDontSee('Notes');
    }

    public function test_shows_integration_badges_and_filter(): void
    {
        $this->package(['compatibility' => ['integrations' => ['stripe', 'paypal']]]);
        $this->package([
            'package_name' => 'plain-app',
            'display_name' => 'Plain App',
            'slug' => 'plain-app',
            'compatibility' => ['integration' => 'github'],
        ]);

        Livewire::test(ModuleStore::class)
            ->assertSee('Stripe')
            ->assertSee('Paypal')
            ->set('integration', 'stripe')
            ->assertSee('Notes')
            ->assertDontSee('Plain App');
    }

    public function test_shows_data_location_badge_and_filter(): void
    {
        $this->package(['compatibility' => ['data_location' => 'eu-nl']]);
        $this->package([
            'package_name' => 'us-app',
            'display_name' => 'Us App',
            'slug' => 'us-app',
            'compatibility' => ['region' => 'us-east'],
        ]);

        Livewire::test(ModuleStore::class)
            ->assertSee('EU-NL')
            ->set('dataLocation', 'eu-nl')
            ->assertSee('Notes')
            ->assertDontSee('Us App');
    }

    public function test_paginates_results_per_page(): void
    {
        for ($i = 1; $i <= 15; $i++) {
            $this->package([
                'package_name' => 'alpha-'.$i,
                'display_name' => 'Alpha'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                'slug' => 'alpha-'.$i,
            ]);
        }

        Livewire::test(ModuleStore::class)
            ->set('search', 'alpha')
            ->assertSee('Alpha01')
            ->assertDontSee('Alpha13')
            ->set('page', 2)
            ->assertSee('Alpha13')
            ->assertDontSee('Alpha01');
    }

    public function test_remembers_per_page_per_user(): void
    {
        $this->package([]);

        Livewire::test(ModuleStore::class)
            ->set('perPage', 48)
            ->assertSet('perPage', 48);

        $this->assertDatabaseHas('store_user_preferences', [
            'user_id' => auth()->id(),
            'per_page' => 48,
        ]);

        Livewire::test(ModuleStore::class)
            ->assertSet('perPage', 48);
    }

    public function test_remembers_view_mode_per_user(): void
    {
        $this->package([]);

        Livewire::test(ModuleStore::class)
            ->set('viewMode', 'list')
            ->assertSet('viewMode', 'list');

        $this->assertDatabaseHas('store_user_preferences', [
            'user_id' => auth()->id(),
            'view_mode' => 'list',
        ]);

        Livewire::test(ModuleStore::class)
            ->assertSet('viewMode', 'list');
    }

    public function test_remembers_sort_per_user(): void
    {
        $this->package([]);

        Livewire::test(ModuleStore::class)
            ->set('sort', 'downloads')
            ->assertSet('sort', 'downloads');

        $this->assertDatabaseHas('store_user_preferences', [
            'user_id' => auth()->id(),
            'sort_mode' => 'downloads',
        ]);

        Livewire::test(ModuleStore::class)
            ->assertSet('sort', 'downloads');
    }

    public function test_remembers_density_per_user(): void
    {
        $this->package([]);

        Livewire::test(ModuleStore::class)
            ->set('density', 'compact')
            ->assertSet('density', 'compact')
            ->assertSee('gap-2');

        $this->assertDatabaseHas('store_user_preferences', [
            'user_id' => auth()->id(),
            'density' => 'compact',
        ]);

        Livewire::test(ModuleStore::class)
            ->assertSet('density', 'compact');
    }

    public function test_remembers_grid_columns_per_user(): void
    {
        $this->package([]);

        Livewire::test(ModuleStore::class)
            ->set('columns', 4)
            ->assertSet('columns', 4)
            ->assertSee('xl:grid-cols-4');

        $this->assertDatabaseHas('store_user_preferences', [
            'user_id' => auth()->id(),
            'grid_columns' => 4,
        ]);

        Livewire::test(ModuleStore::class)
            ->assertSet('columns', 4);
    }

    public function test_resets_view_preferences_to_defaults(): void
    {
        $this->package([]);

        Livewire::test(ModuleStore::class)
            ->set('perPage', 48)
            ->set('viewMode', 'list')
            ->set('density', 'compact')
            ->set('columns', 4)
            ->set('sort', 'downloads')
            ->call('resetPreferences')
            ->assertSet('perPage', 12)
            ->assertSet('viewMode', 'grid')
            ->assertSet('density', 'comfortable')
            ->assertSet('columns', 3)
            ->assertSet('sort', 'name')
            ->assertSee('View preferences');

        $this->assertDatabaseHas('store_user_preferences', [
            'user_id' => auth()->id(),
            'per_page' => 12,
            'view_mode' => 'grid',
            'density' => 'comfortable',
            'grid_columns' => 3,
            'sort_mode' => 'name',
        ]);
    }

    public function test_reset_filters_clears_metadata_filters_and_preferences(): void
    {
        $this->package(['compatibility' => ['php' => '8.4', 'disk' => '1G', 'languages' => ['en'], 'integrations' => ['stripe'], 'maintenance_status' => 'active']]);

        Livewire::test(ModuleStore::class)
            ->set('phpVersion', '8.4')
            ->set('disk', '1G')
            ->set('language', 'en')
            ->set('integration', 'stripe')
            ->set('maintenanceStatus', 'active')
            ->set('perPage', 48)
            ->set('sort', 'downloads')
            ->call('resetFilters')
            ->assertSet('phpVersion', '')
            ->assertSet('disk', '')
            ->assertSet('language', '')
            ->assertSet('integration', '')
            ->assertSet('maintenanceStatus', '')
            ->assertSet('perPage', 12)
            ->assertSet('sort', 'name')
            ->assertSet('page', 1);

        $this->assertDatabaseHas('store_user_preferences', [
            'user_id' => auth()->id(),
            'per_page' => 12,
            'sort_mode' => 'name',
        ]);
    }

    public function test_shows_active_filter_chips_and_clears_one(): void
    {
        $this->package(['compatibility' => ['php' => '8.4']]);
        $this->package([
            'package_name' => 'legacy-app',
            'display_name' => 'Legacy App',
            'slug' => 'legacy-app',
            'compatibility' => ['php' => '8.2'],
        ]);

        Livewire::test(ModuleStore::class)
            ->set('phpVersion', '8.4')
            ->assertSee('1 active filter:')
            ->assertSee('Clear all')
            ->assertSee('1 result')
            ->assertSee('PHP: 8.4')
            ->assertSee('Notes')
            ->assertDontSee('Legacy App')
            ->call('clearFilter', 'phpVersion')
            ->assertSet('phpVersion', '')
            ->assertSee('Legacy App');
    }

    public function test_active_filter_chips_show_above_dashboard_area(): void
    {
        $this->package([
            'is_featured' => true,
            'compatibility' => ['php' => '8.4'],
        ]);

        Livewire::test(ModuleStore::class)
            ->set('phpVersion', '8.4')
            ->set('database', 'mysql')
            ->assertSee('2 active filters:')
            ->assertSee('PHP: 8.4')
            ->assertDontSee('Featured apps');
    }

    public function test_shows_result_count_in_preferences_bar(): void
    {
        $this->package(['compatibility' => ['php' => '8.4']]);
        $this->package([
            'package_name' => 'second-app',
            'display_name' => 'Second App',
            'slug' => 'second-app',
            'compatibility' => ['php' => '8.2'],
        ]);

        Livewire::test(ModuleStore::class)
            ->assertSee('2 results')
            ->set('phpVersion', '8.4')
            ->assertSee('1 result')
            ->assertDontSee('2 results');
    }

    public function test_restores_page_from_url_query(): void
    {
        for ($i = 1; $i <= 15; $i++) {
            $this->package([
                'package_name' => 'alpha-'.$i,
                'display_name' => 'Alpha'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                'slug' => 'alpha-'.$i,
            ]);
        }

        $this->get(route('modules.store', ['search' => 'alpha', 'page' => 2]))
            ->assertOk()
            ->assertSee('Alpha13')
            ->assertDontSee('Alpha01');

        $storeUrl = route('modules.store', ['search' => 'alpha', 'page' => 2]);

        $this->from($storeUrl)
            ->get(route('modules.store.show', 'alpha-1'))
            ->assertOk()
            ->assertSee('page=2', false);
    }

    public function test_store_page_includes_scroll_restore_script(): void
    {
        $this->package([]);

        $this->get(route('modules.store'))
            ->assertOk()
            ->assertSee('spikster-store-scroll:v1', false)
            ->assertSee('sessionStorage', false);
    }

    public function test_shows_active_filter_count_in_preferences_bar(): void
    {
        $this->package(['compatibility' => ['php' => '8.4', 'database' => 'mysql']]);

        Livewire::test(ModuleStore::class)
            ->set('phpVersion', '8.4')
            ->set('database', 'mysql')
            ->assertSee('2 active filters')
            ->assertSee('1 result');
    }

    public function test_active_filters_bar_shows_with_search_only(): void
    {
        $this->package(['description' => 'Send invoices to clients.']);
        $this->package([
            'package_name' => 'diary-app',
            'display_name' => 'Diary App',
            'slug' => 'diary-app',
            'description' => 'Keep a daily diary.',
        ]);

        Livewire::test(ModuleStore::class)
            ->set('search', 'invoices')
            ->assertSee('1 active filter:')
            ->assertSee('Search: invoices')
            ->assertSee('1 result')
            ->assertSee('Clear all')
            ->call('resetFilters')
            ->assertSet('search', '')
            ->assertSee('Diary App');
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
