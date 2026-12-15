<?php

namespace Tests\Feature\Livewire;

use App\Livewire\ModuleStore;
use App\Livewire\ModuleStoreAdmin;
use App\Models\ModuleMarketplace;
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
