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

class CloudflareDnsSyncApiTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');
        $this->headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];

        config()->set('services.cloudflare.api_token', 'test-token');
        config()->set('services.cloudflare.account_id', 'test-account');
    }

    private function fakeCloudflare(): void
    {
        $zoneId = str_repeat('a', 32);

        Http::fake(function (Request $request) use ($zoneId) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            $recordsPath = "/client/v4/zones/{$zoneId}/dns_records";

            if ($request->method() === 'GET' && $path === '/client/v4/zones') {
                return Http::response([
                    'success' => true,
                    'result' => [['id' => $zoneId, 'name' => 'example.test']],
                ]);
            }

            if ($request->method() === 'GET' && $path === $recordsPath) {
                return Http::response(['success' => true, 'result' => []]);
            }

            if ($request->method() === 'POST' && $path === $recordsPath) {
                return Http::response(['success' => true, 'result' => ['id' => 'new-id']]);
            }

            return Http::response(['success' => false], 404);
        });
    }

    public function test_preview_returns_the_plan_without_writing(): void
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
        $this->fakeCloudflare();

        $this->getJson("/api/domains/{$domain->domain_id}/dns/cloudflare/preview", $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('mode', 'preview')
            ->assertJsonPath('zone', 'example.test')
            ->assertJsonPath('changes.0.action', 'create');

        $writes = Http::recorded()->filter(fn (array $call) => $call[0]->method() === 'POST');
        $this->assertSame(0, $writes->count());
    }

    public function test_sync_creates_the_records(): void
    {
        $domain = Domain::factory()->create(['domain' => 'example.test']);
        DnsRecord::create([
            'domain_id' => $domain->domain_id,
            'site_id' => $domain->domain_id,
            'zone' => '@',
            'type' => 'TXT',
            'value' => 'v=spf1 -all',
            'ttl' => 3600,
        ]);
        $this->fakeCloudflare();

        $this->postJson("/api/domains/{$domain->domain_id}/dns/cloudflare/sync", [], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('mode', 'live')
            ->assertJsonPath('created', 1);

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request['content'] === 'v=spf1 -all');
    }

    public function test_unknown_domain_returns_not_found(): void
    {
        $this->fakeCloudflare();

        $this->getJson('/api/domains/does-not-exist/dns/cloudflare/preview', $this->headers)
            ->assertNotFound();
    }

    public function test_unconfigured_cloudflare_returns_unprocessable(): void
    {
        config()->set('services.cloudflare.api_token', null);
        $domain = Domain::factory()->create(['domain' => 'example.test']);

        $this->getJson("/api/domains/{$domain->domain_id}/dns/cloudflare/preview", $this->headers)
            ->assertUnprocessable();
    }

    public function test_preview_requires_authentication(): void
    {
        $domain = Domain::factory()->create(['domain' => 'example.test']);

        $this->getJson("/api/domains/{$domain->domain_id}/dns/cloudflare/preview")
            ->assertUnauthorized();
    }
}
