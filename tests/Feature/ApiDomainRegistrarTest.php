<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Registrar\TransIpRegistrar;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ApiDomainRegistrarTest extends TestCase
{
    private const BASE = 'https://api.example.test/v6';

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');
        $this->headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];

        config()->set('registrars', [
            'default' => 'transip',
            'providers' => [
                'transip' => [
                    'driver' => 'transip',
                    'login' => 'panel-user',
                    'private_key' => 'test-key',
                    'base_url' => self::BASE,
                ],
            ],
        ]);

        $this->app->bind(TransIpRegistrar::class, function ($app, array $parameters) {
            return new class($parameters['login'], $parameters['privateKey'], $parameters['baseUrl']) extends TransIpRegistrar
            {
                protected function sign(string $body): string
                {
                    return 'test-signature';
                }
            };
        });

        Http::preventStrayRequests();
    }

    public function test_it_lists_the_configured_registrars(): void
    {
        $this->getJson('/api/domains/registrars', $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('providers.0.name', 'transip')
            ->assertJsonPath('providers.0.configured', true);
    }

    public function test_register_requires_confirmation_before_a_request(): void
    {
        Http::fake();

        $this->postJson('/api/domains/register', ['domain' => 'example.nl'], $this->headers)
            ->assertStatus(422)
            ->assertJsonValidationErrors('confirm');

        Http::assertNothingSent();
    }

    public function test_register_places_an_order_and_logs_it(): void
    {
        $this->fakeRegistrar();

        $this->postJson('/api/domains/register', [
            'domain' => 'example.nl',
            'nameservers' => ['ns1.example.com'],
            'confirm' => true,
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('provider', 'transip')
            ->assertJsonPath('action', 'register')
            ->assertJsonPath('status', 'ordered');

        Http::assertSent(fn (Request $request): bool => $request->url() === self::BASE.'/domains'
            && $request['domainName'] === 'example.nl'
            && $request['nameservers'][0]['hostname'] === 'ns1.example.com');

        $this->assertDatabaseHas('audit_logs', ['event_type' => 'domain_register']);
    }

    public function test_transfer_places_an_order(): void
    {
        $this->fakeRegistrar();

        $this->postJson('/api/domains/transfer', [
            'domain' => 'example.nl',
            'auth_code' => 'transfer-code',
            'confirm' => true,
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('action', 'transfer');

        Http::assertSent(fn (Request $request): bool => $request->url() === self::BASE.'/domains'
            && $request['authCode'] === 'transfer-code');
    }

    public function test_an_unknown_registrar_is_rejected(): void
    {
        Http::fake();

        $this->postJson('/api/domains/register', [
            'domain' => 'example.nl',
            'provider' => 'missing',
            'confirm' => true,
        ], $this->headers)
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        Http::assertNothingSent();
    }

    public function test_a_local_name_is_rejected(): void
    {
        Http::fake();

        $this->postJson('/api/domains/register', [
            'domain' => 'localhost',
            'confirm' => true,
        ], $this->headers)->assertStatus(422);

        Http::assertNothingSent();
    }

    private function fakeRegistrar(): void
    {
        Http::fake([
            self::BASE.'/auth' => Http::response(['token' => 'signed-token'], 200),
            self::BASE.'/domains' => Http::response('', 201),
        ]);
    }
}
