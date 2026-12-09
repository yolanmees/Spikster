<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\SiteToolsService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteToolsBackLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_tools_page_links_back_to_the_site_list(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');
        $site = Site::factory()->create();

        $this->mock(SiteToolsService::class)
            ->shouldReceive('detect')
            ->once()
            ->andReturn(['type' => 'unknown']);

        $this->actingAs($user)
            ->get(route('site.tools', $site))
            ->assertOk()
            ->assertSee(route('site.list'), false);
    }
}
