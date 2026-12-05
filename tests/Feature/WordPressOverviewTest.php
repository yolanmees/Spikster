<?php

namespace Tests\Feature;

use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Models\Wordpress;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WordPressOverviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function wordpress(Site $site, string $path): Wordpress
    {
        return Wordpress::create([
            'path' => $path,
            'username' => 'admin',
            'password' => 'secret-wp-password',
            'site_id' => $site->site_id,
            'database_id' => Database::create([
                'site_id' => $site->site_id,
                'user_id' => User::factory()->create()->getKey(),
                'database_name' => 'wp_overview_test',
            ])->getKey(),
            'database_user_id' => tap(new DatabaseUser, function (DatabaseUser $user) use ($site): void {
                $user->site_id = $site->site_id;
                $user->user_id = User::factory()->create()->getKey();
                $user->username = 'wp_user';
                $user->password = 'secret';
                $user->save();
            })->getKey(),
        ]);
    }

    public function test_admin_sees_all_installations_without_passwords(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));

        $first = Site::factory()->create(['domain' => 'first-example.test']);
        $second = Site::factory()->create(['domain' => 'second-example.test']);
        $this->wordpress($first, '/blog');
        $this->wordpress($second, '/shop');

        $response = $this->get(route('wordpress.overview'));

        $response->assertOk()
            ->assertSee('first-example.test')
            ->assertSee('second-example.test')
            ->assertSee('/blog')
            ->assertSee('/shop')
            ->assertSee(route('site.wordpress', $first->site_id), false)
            ->assertDontSee('secret-wp-password');
    }

    public function test_user_sees_only_installations_on_own_server(): void
    {
        $user = User::factory()->create();
        $ownServer = Server::factory()->create(['user_id' => $user->id]);
        $otherServer = Server::factory()->create(['user_id' => User::factory()->create()->id]);

        $own = Site::factory()->forServer($ownServer)->create(['domain' => 'own-example.test']);
        $other = Site::factory()->forServer($otherServer)->create(['domain' => 'other-example.test']);
        $this->wordpress($own, '/own-blog');
        $this->wordpress($other, '/other-blog');

        $this->actingAs($user)->get(route('wordpress.overview'))
            ->assertOk()
            ->assertSee('own-example.test')
            ->assertSee('/own-blog')
            ->assertDontSee('other-example.test')
            ->assertDontSee('/other-blog');
    }

    public function test_search_filters_by_site_or_path(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));

        $site = Site::factory()->create(['domain' => 'search-example.test']);
        $this->wordpress($site, '/unique-blog-path');
        $other = Site::factory()->create(['domain' => 'hidden-example.test']);
        $this->wordpress($other, '/other-path');

        $this->get(route('wordpress.overview', ['search' => 'unique-blog-path']))
            ->assertOk()
            ->assertSee('search-example.test')
            ->assertSee('/unique-blog-path')
            ->assertDontSee('hidden-example.test')
            ->assertDontSee('/other-path');

        $this->get(route('wordpress.overview', ['search' => 'search-example.test']))
            ->assertOk()
            ->assertSee('search-example.test')
            ->assertDontSee('hidden-example.test');
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('wordpress.overview'))->assertRedirect(route('login'));
    }
}
