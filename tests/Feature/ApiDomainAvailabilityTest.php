<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ApiDomainAvailabilityTest extends TestCase
{
    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');
        $this->headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];
    }

    public function test_check_reports_a_free_domain(): void
    {
        Http::fake([
            'https://rdap.org/domain/free-name.example' => Http::response('{}', 404),
        ]);

        $this->postJson('/api/domains/availability', ['domain' => ' Free-Name.Example. '], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('domain', 'free-name.example')
            ->assertJsonPath('status', 'available');

        Http::assertSent(fn ($request) => $request->url() === 'https://rdap.org/domain/free-name.example');
    }

    public function test_check_reports_a_registered_domain(): void
    {
        Http::fake([
            'https://rdap.org/domain/taken.example' => Http::response('{}', 200),
        ]);

        $this->postJson('/api/domains/availability', ['domain' => 'taken.example'], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('domain', 'taken.example')
            ->assertJsonPath('status', 'registered');
    }

    public function test_check_reports_unknown_when_rdap_fails(): void
    {
        Http::fake([
            'https://rdap.org/domain/offline.example' => Http::response('{}', 500),
        ]);

        $this->postJson('/api/domains/availability', ['domain' => 'offline.example'], $this->headers)
            ->assertOk()
            ->assertJsonPath('status', 'unknown');
    }

    public function test_check_rejects_a_local_name(): void
    {
        Http::fake();

        $this->postJson('/api/domains/availability', ['domain' => 'localhost'], $this->headers)
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        Http::assertNothingSent();
    }
}
