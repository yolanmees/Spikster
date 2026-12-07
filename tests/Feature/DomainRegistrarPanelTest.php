<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Registrar\TransIpRegistrar;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DomainRegistrarPanelTest extends TestCase
{
    private const BASE = 'https://api.example.test/v6';

    protected function setUp(): void
    {
        parent::setUp();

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

    public function test_the_domain_page_shows_the_registrar_card(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('domain.list'))
            ->assertOk()
            ->assertSee('Register or transfer a domain')
            ->assertSee('transip');
    }

    public function test_a_paid_order_needs_confirmation(): void
    {
        Http::fake();

        $this->actingAs(User::factory()->create())
            ->post(route('domain.registrar.register'), ['domain' => 'example.nl'])
            ->assertSessionHasErrors('confirm');

        Http::assertNothingSent();
    }

    public function test_a_confirmed_order_is_placed_from_the_panel(): void
    {
        $this->fakeRegistrar();

        $this->actingAs(User::factory()->create())
            ->post(route('domain.registrar.register'), [
                'domain' => 'example.nl',
                'nameservers' => 'ns1.example.com, ns2.example.com',
                'confirm' => '1',
            ])
            ->assertRedirect(route('domain.list'))
            ->assertSessionHas('registrar_result.action', 'register');

        Http::assertSent(fn (Request $request): bool => $request->url() === self::BASE.'/domains'
            && $request['nameservers'][1]['hostname'] === 'ns2.example.com');
    }

    public function test_a_confirmed_transfer_is_placed_from_the_panel(): void
    {
        $this->fakeRegistrar();

        $this->actingAs(User::factory()->create())
            ->post(route('domain.registrar.transfer'), [
                'domain' => 'example.nl',
                'auth_code' => 'transfer-code',
                'confirm' => '1',
            ])
            ->assertRedirect(route('domain.list'))
            ->assertSessionHas('registrar_result.action', 'transfer');

        Http::assertSent(fn (Request $request): bool => $request->url() === self::BASE.'/domains'
            && $request['authCode'] === 'transfer-code');
    }

    private function fakeRegistrar(): void
    {
        Http::fake([
            self::BASE.'/auth' => Http::response(['token' => 'signed-token'], 200),
            self::BASE.'/domains' => Http::response('', 201),
        ]);
    }
}
