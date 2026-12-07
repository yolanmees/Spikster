<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\SiteTable;
use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SiteCloneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('createSite')->willReturn(true);
        $daemon->method('cloneSite')->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);
    }

    public function test_clone_action_copies_site_with_new_domain(): void
    {
        $source = Site::factory()->create(['php' => '8.3']);

        Livewire::test(SiteTable::class)
            ->call('startClone', $source->site_id)
            ->assertSet('showCloneModal', true)
            ->assertSet('clonePhp', '8.3')
            ->set('cloneDomain', 'ui-clone.example.com')
            ->call('cloneSite')
            ->assertSet('showCloneModal', false)
            ->assertSee('Site cloned to ui-clone.example.com.');

        $this->assertDatabaseHas('sites', [
            'domain' => 'ui-clone.example.com',
            'server_id' => $source->server_id,
            'php' => '8.3',
        ]);
    }

    public function test_clone_requires_create_permission(): void
    {
        $source = Site::factory()->create();
        $this->actingAs(User::factory()->create());

        Livewire::test(SiteTable::class)
            ->call('startClone', $source->site_id)
            ->assertSet('showCloneModal', false)
            ->assertSet('cloneSiteId', null);
    }
}
