<?php

namespace Tests\Feature\Livewire;

use App\Livewire\GlobalSearch;
use App\Models\Domain;
use App\Models\EmailAccount;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use Livewire\Livewire;
use Tests\TestCase;

class GlobalSearchTest extends TestCase
{
    public function test_search_shows_grouped_results(): void
    {
        $server = Server::factory()->create(['name' => 'Alpha Server']);
        $site = Site::factory()->create(['domain' => 'alpha.example', 'server_id' => $server->id]);
        Domain::factory()->forSite($site)->create(['domain' => 'www.alpha.example']);
        EmailAccount::create([
            'site_id' => $site->id,
            'email' => 'hello@alpha.example',
            'password' => 'secret',
        ]);

        Livewire::test(GlobalSearch::class)
            ->set('query', 'alpha')
            ->assertSet('searched', true)
            ->assertSee('alpha.example')
            ->assertSee('www.alpha.example')
            ->assertSee('hello@alpha.example')
            ->assertSee('Alpha Server');
    }

    public function test_short_query_clears_results(): void
    {
        Site::factory()->create(['domain' => 'alpha.example']);

        Livewire::test(GlobalSearch::class)
            ->set('query', 'alpha')
            ->assertSet('searched', true)
            ->set('query', 'a')
            ->assertSet('searched', false)
            ->assertSet('results.sites', [])
            ->assertDontSee('alpha.example');
    }

    public function test_clear_resets_the_search(): void
    {
        Site::factory()->create(['domain' => 'alpha.example']);

        Livewire::test(GlobalSearch::class)
            ->set('query', 'alpha')
            ->call('clear')
            ->assertSet('query', '')
            ->assertSet('searched', false)
            ->assertDontSee('alpha.example');
    }

    public function test_search_is_visible_in_the_topbar(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/dashboard')
            ->assertOk()
            ->assertSeeLivewire(GlobalSearch::class);
    }
}
