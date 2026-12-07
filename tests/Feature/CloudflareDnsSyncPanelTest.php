<?php

namespace Tests\Feature;

use App\Models\DnsRecord;
use App\Models\Domain;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CloudflareDnsSyncPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');
        $this->actingAs($user);

        config()->set('services.cloudflare.api_token', 'test-token');
        config()->set('services.cloudflare.account_id', 'test-account');
    }

    private function domain(): Domain
    {
        $domain = Domain::factory()->create(['domain' => 'example.test']);

        DnsRecord::create([
            'domain_id' => $domain->domain_id,
            'site_id' => $domain->domain_id,
            'zone' => 'www',
            'type' => 'A',
            'value' => '192.0.2.10',
            'ttl' => 3600,
        ]);

        $zoneId = str_repeat('a', 32);

        Http::fake(function (Request $request) use ($zoneId) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            $recordsPath = "/client/v4/zones/{$zoneId}/dns_records";

            if ($request->method() === 'GET' && $path === '/client/v4/zones') {
                return Http::response(['success' => true, 'result' => [['id' => $zoneId, 'name' => 'example.test']]]);
            }

            if ($request->method() === 'GET' && $path === $recordsPath) {
                return Http::response(['success' => true, 'result' => []]);
            }

            return Http::response(['success' => false], 404);
        });

        return $domain;
    }

    public function test_preview_route_flashes_the_plan(): void
    {
        $domain = $this->domain();

        $this->post(route('domain.dns.cloudflare.preview', $domain->domain_id))
            ->assertRedirect(route('domain.show', $domain->domain_id))
            ->assertSessionHas('cloudflareSync.mode', 'preview')
            ->assertSessionHas('cloudflareSync.changes.0.action', 'create');
    }

    public function test_sync_route_requires_confirmation(): void
    {
        $domain = $this->domain();

        $this->post(route('domain.dns.cloudflare.sync', $domain->domain_id))
            ->assertSessionHasErrors('confirm');
    }

    public function test_domain_page_shows_detected_cloudflare_and_one_click_button(): void
    {
        Http::fake(function (Request $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);

            if ($path === '/dns-query') {
                return Http::response([
                    'Answer' => [['data' => 'aria.ns.cloudflare.com.']],
                ]);
            }

            $zoneId = str_repeat('a', 32);
            if ($path === '/client/v4/zones') {
                return Http::response(['success' => true, 'result' => [['id' => $zoneId, 'name' => 'example.test']]]);
            }

            if ($path === "/client/v4/zones/{$zoneId}/dns_records") {
                return Http::response(['success' => true, 'result' => []]);
            }

            return Http::response(['success' => false], 404);
        });

        $domain = Domain::factory()->create(['domain' => 'example.test']);

        $this->get(route('domain.show', $domain->domain_id))
            ->assertOk()
            ->assertSee('Cloudflare nameservers detected')
            ->assertSee('Create records in Cloudflare');
    }

    public function test_domain_page_hides_button_without_api_token(): void
    {
        config()->set('services.cloudflare.api_token', null);

        Http::fake(function (Request $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);

            if ($path === '/dns-query') {
                return Http::response([
                    'Answer' => [['data' => 'tom.ns.cloudflare.com.']],
                ]);
            }

            return Http::response(['success' => false], 404);
        });

        $domain = Domain::factory()->create(['domain' => 'example.test']);

        $this->get(route('domain.show', $domain->domain_id))
            ->assertOk()
            ->assertSee('Add a Cloudflare token in Settings first.')
            ->assertDontSee('Create records in Cloudflare');
    }
}
