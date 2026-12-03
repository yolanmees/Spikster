<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\LogSearchService;
use Tests\TestCase;

class LogSearchApiTest extends TestCase
{
    public function test_authenticated_user_can_search_all_logs(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('log-search-test')->plainTextToken;

        $search = $this->createMock(LogSearchService::class);
        $search->expects($this->once())
            ->method('search')
            ->with('192.0.2.10')
            ->willReturn([
                'term' => '192.0.2.10',
                'matches' => [
                    ['log' => 'nginx_access.log', 'line' => 4, 'content' => 'client 192.0.2.10'],
                ],
                'truncated' => false,
            ]);
        $this->app->instance(LogSearchService::class, $search);

        $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->getJson('/api/logs/search?term=192.0.2.10')
            ->assertOk()
            ->assertJsonPath('term', '192.0.2.10')
            ->assertJsonPath('matches.0.log', 'nginx_access.log')
            ->assertJsonPath('matches.0.line', 4)
            ->assertJsonPath('truncated', false);
    }

    public function test_search_requires_authentication(): void
    {
        $this->getJson('/api/logs/search?term=example.test')->assertUnauthorized();
    }

    public function test_short_terms_are_rejected(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('log-search-test')->plainTextToken;

        $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->getJson('/api/logs/search?term=a')
            ->assertStatus(422)
            ->assertJsonValidationErrors('term');
    }
}
