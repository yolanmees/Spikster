<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LogSearchPanelTest extends TestCase
{
    public function test_search_page_shows_matching_lines_from_the_server(): void
    {
        $server = Server::factory()->create(['ip' => '192.0.2.55']);

        Http::fake([
            'http://192.0.2.55/api/logs/search*' => Http::response([
                'term' => 'example.test',
                'matches' => [
                    ['log' => 'laravel.log', 'line' => 7, 'content' => 'Visit from 192.0.2.10 to example.test'],
                ],
                'truncated' => false,
            ]),
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('logs.search', ['server_id' => $server->server_id, 'term' => 'example.test']))
            ->assertOk()
            ->assertSee('Visit from 192.0.2.10 to example.test', false)
            ->assertSee('laravel.log')
            ->assertViewHas('error', null);

        Http::assertSent(fn (Request $request): bool => $request['term'] === 'example.test');
    }

    public function test_search_page_reports_a_reachable_server_error(): void
    {
        $server = Server::factory()->create(['ip' => '192.0.2.56']);

        Http::fake([
            'http://192.0.2.56/api/logs/search*' => Http::response(['message' => 'error'], 500),
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('logs.search', ['server_id' => $server->server_id, 'term' => 'example.test']))
            ->assertOk()
            ->assertSee('The server could not search its logs.');
    }

    public function test_short_terms_are_not_sent_to_the_server(): void
    {
        $server = Server::factory()->create(['ip' => '192.0.2.57']);
        Http::fake();

        $this->actingAs(User::factory()->create())
            ->get(route('logs.search', ['server_id' => $server->server_id, 'term' => 'a']))
            ->assertOk()
            ->assertSee('Enter 2 to 100 characters.');

        Http::assertNothingSent();
    }

    public function test_search_page_requires_login(): void
    {
        $server = Server::factory()->create();

        $this->get(route('logs.search', $server->server_id))->assertRedirect();
    }
}
