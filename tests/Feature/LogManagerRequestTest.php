<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LogManagerRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_reads_the_log_list_from_the_server(): void
    {
        $server = Server::factory()->create(['ip' => '192.0.2.60']);

        Http::fake([
            'http://192.0.2.60/api/logs' => Http::response([
                'logs' => [['name' => 'laravel.log', 'size' => 10, 'modified' => 1]],
                'server_logs' => [],
            ]),
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('logs.index', $server->server_id))
            ->assertOk()
            ->assertViewHas('error', null)
            ->assertSee('laravel.log');

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://192.0.2.60/api/logs');
    }

    public function test_index_shows_an_error_when_the_server_is_offline(): void
    {
        $server = Server::factory()->create(['ip' => '192.0.2.61']);
        Http::fake(fn () => throw new ConnectionException('offline'));

        $this->actingAs(User::factory()->create())
            ->get(route('logs.index', $server->server_id))
            ->assertOk()
            ->assertViewHas('logs', ['logs' => [], 'server_logs' => []])
            ->assertSee('The server is not reachable right now.');
    }

    public function test_show_reads_one_log_from_the_server(): void
    {
        $server = Server::factory()->create(['ip' => '192.0.2.62']);

        Http::fake([
            'http://192.0.2.62/api/logs/laravel.log' => Http::response([
                'name' => 'laravel.log',
                'log' => 'a recorded log line',
            ]),
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('logs.show', ['server_id' => $server->server_id, 'log' => 'laravel.log']))
            ->assertOk()
            ->assertSee('a recorded log line', false);
    }

    public function test_show_returns_a_bad_gateway_when_the_server_is_offline(): void
    {
        $server = Server::factory()->create(['ip' => '192.0.2.63']);
        Http::fake(fn () => throw new ConnectionException('offline'));

        $this->actingAs(User::factory()->create())
            ->get(route('logs.show', ['server_id' => $server->server_id, 'log' => 'laravel.log']))
            ->assertStatus(502);
    }

    public function test_download_returns_the_remote_file(): void
    {
        $server = Server::factory()->create(['ip' => '192.0.2.64']);

        Http::fake([
            'http://192.0.2.64/api/logs/laravel.log/download' => Http::response('the log body'),
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('logs.download', ['server_id' => $server->server_id, 'log' => 'laravel.log']))
            ->assertOk()
            ->assertSee('the log body', false);
    }

    public function test_delete_sends_a_delete_request_to_the_server(): void
    {
        $server = Server::factory()->create(['ip' => '192.0.2.65']);

        Http::fake([
            'http://192.0.2.65/api/logs/laravel.log' => Http::response(['success' => true]),
        ]);

        $this->actingAs(User::factory()->create())
            ->delete(route('logs.delete', ['server_id' => $server->server_id, 'log' => 'laravel.log']))
            ->assertRedirect(route('logs.index', $server->server_id))
            ->assertSessionHas('success', 'Log file deleted successfully');

        Http::assertSent(fn (ClientRequest $request): bool => $request->method() === 'DELETE');
    }
}
