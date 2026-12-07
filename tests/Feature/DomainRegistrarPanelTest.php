<?php

namespace Tests\Feature;

use App\Models\Domain;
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

    public function test_the_domain_page_shows_the_registrar_nameserver_card(): void
    {
        $domain = Domain::factory()->create(['domain' => 'example.nl']);

        $this->actingAs(User::factory()->create())
            ->get(route('domain.show', $domain->domain_id))
            ->assertOk()
            ->assertSee('Registrar nameservers and glue')
            ->assertSee('ns1.'.$domain->domain);
    }

    public function test_nameservers_are_changed_from_the_domain_page(): void
    {
        $domain = Domain::factory()->create(['domain' => 'example.nl']);
        $this->fakeRegistrar();
        Http::fake([
            self::BASE.'/auth' => Http::response(['token' => 'signed-token'], 200),
            self::BASE.'/domains/example.nl/nameservers' => Http::response('', 200),
        ]);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.registrar.nameservers', $domain->domain_id), [
                'nameservers' => 'ns1.example.com, ns2.example.com',
                'confirm' => '1',
            ])
            ->assertRedirect(route('domain.show', $domain->domain_id))
            ->assertSessionHas('registrar_result.action', 'nameservers');

        Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT'
            && $request->url() === self::BASE.'/domains/example.nl/nameservers'
            && $request['nameservers'][1]['hostname'] === 'ns2.example.com');
    }

    public function test_glue_records_are_changed_from_the_domain_page(): void
    {
        $domain = Domain::factory()->create(['domain' => 'example.nl']);
        Http::fake([
            self::BASE.'/auth' => Http::response(['token' => 'signed-token'], 200),
            self::BASE.'/domains/example.nl/glue-records' => Http::response('', 200),
        ]);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.registrar.glue', $domain->domain_id), [
                'records' => 'ns1.example.nl 192.0.2.10',
                'confirm' => '1',
            ])
            ->assertRedirect(route('domain.show', $domain->domain_id))
            ->assertSessionHas('registrar_result.action', 'glue_records');

        Http::assertSent(fn (Request $request): bool => $request->url() === self::BASE.'/domains/example.nl/glue-records'
            && $request['glueRecords'][0]['ipv4'] === '192.0.2.10');
    }

    public function test_a_panel_change_needs_confirmation(): void
    {
        $domain = Domain::factory()->create(['domain' => 'example.nl']);
        Http::fake();

        $this->actingAs(User::factory()->create())
            ->post(route('domain.registrar.nameservers', $domain->domain_id), [
                'nameservers' => 'ns1.example.com',
            ])->assertSessionHasErrors('confirm');

        $this->actingAs(User::factory()->create())
            ->post(route('domain.registrar.glue', $domain->domain_id), [
                'records' => 'ns1.example.nl 192.0.2.10',
            ])->assertSessionHasErrors('confirm');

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
