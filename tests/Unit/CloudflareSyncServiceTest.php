<?php

namespace Tests\Unit;

use App\Models\DnsRecord;
use App\Models\Domain;
use App\Services\CloudflareService;
use App\Services\CloudflareSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class CloudflareSyncServiceTest extends TestCase
{
    use RefreshDatabase;

    private string $zoneId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->zoneId = str_repeat('a', 32);
        config()->set('services.cloudflare.api_token', 'test-token');
        config()->set('services.cloudflare.account_id', 'test-account');
    }

    private function domain(): Domain
    {
        return Domain::factory()->create(['domain' => 'example.test']);
    }

    private function service(): CloudflareSyncService
    {
        return new CloudflareSyncService(app(CloudflareService::class));
    }

    /**
     * @param  list<array<string, mixed>>  $records
     */
    private function fakeCloudflare(array $records = []): void
    {
        $zoneId = $this->zoneId;

        Http::fake(function (Request $request) use ($zoneId, $records) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            $recordsPath = "/client/v4/zones/{$zoneId}/dns_records";

            if ($request->method() === 'GET' && $path === '/client/v4/zones') {
                return Http::response([
                    'success' => true,
                    'result' => [['id' => $zoneId, 'name' => 'example.test']],
                ]);
            }

            if ($request->method() === 'GET' && $path === $recordsPath) {
                return Http::response(['success' => true, 'result' => $records]);
            }

            if ($request->method() === 'POST' && $path === $recordsPath) {
                return Http::response(['success' => true, 'result' => ['id' => 'new-record-id']]);
            }

            if ($request->method() === 'PUT' && str_starts_with((string) $path, $recordsPath.'/')) {
                return Http::response(['success' => true, 'result' => ['id' => 'updated-record-id']]);
            }

            if ($request->method() === 'DELETE' && str_starts_with((string) $path, $recordsPath.'/')) {
                return Http::response(['success' => true, 'result' => []]);
            }

            return Http::response(['success' => false], 404);
        });
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function record(Domain $domain, string $zone, string $type, string $value, array $extra = []): DnsRecord
    {
        return DnsRecord::create(array_merge([
            'domain_id' => $domain->domain_id,
            'site_id' => $domain->domain_id,
            'zone' => $zone,
            'type' => $type,
            'value' => $value,
            'ttl' => 3600,
        ], $extra));
    }

    public function test_preview_lists_changes_without_writing(): void
    {
        $domain = $this->domain();
        $this->record($domain, 'www', 'A', '192.0.2.10');
        $this->record($domain, '@', 'MX', 'mail.example.test', ['priority' => 10]);
        $this->fakeCloudflare();

        $result = $this->service()->preview($domain);

        $this->assertSame('preview', $result['mode']);
        $this->assertSame('example.test', $result['zone']);
        $this->assertCount(2, $result['changes']);
        $this->assertSame('create', $result['changes'][0]['action']);
        $this->assertSame('www.example.test', $result['changes'][0]['name']);
        $this->assertSame('10 mail.example.test', $result['changes'][1]['content']);

        $writes = Http::recorded()->filter(fn (array $call) => in_array($call[0]->method(), ['POST', 'PUT', 'DELETE'], true));
        $this->assertSame(0, $writes->count());
    }

    public function test_sync_creates_records_with_a_spikster_comment(): void
    {
        $domain = $this->domain();
        $record = $this->record($domain, 'www', 'A', '192.0.2.10');
        $this->fakeCloudflare();

        $result = $this->service()->sync($domain);

        $this->assertSame(1, $result['created']);
        $this->assertSame('live', $result['mode']);

        Http::assertSent(function (Request $request) use ($domain, $record) {
            return $request->method() === 'POST'
                && $request['name'] === 'www.example.test'
                && $request['content'] === '192.0.2.10'
                && $request['comment'] === 'spikster:'.$domain->domain_id.':'.$record->id;
        });
    }

    public function test_sync_updates_a_changed_record_and_keeps_a_matching_one(): void
    {
        $domain = $this->domain();
        $this->record($domain, 'www', 'A', '192.0.2.10');
        $this->record($domain, '@', 'TXT', 'v=spf1 -all');
        $this->fakeCloudflare([
            ['id' => 'old-1', 'type' => 'A', 'name' => 'www.example.test', 'content' => '192.0.2.99', 'ttl' => 3600, 'comment' => ''],
            ['id' => 'old-2', 'type' => 'TXT', 'name' => 'example.test', 'content' => 'v=spf1 -all', 'ttl' => 3600, 'comment' => ''],
        ]);

        $result = $this->service()->sync($domain);

        $this->assertSame(1, $result['updated']);
        $this->assertSame(1, $result['kept']);

        Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
            && str_ends_with($request->url(), '/old-1')
            && $request['content'] === '192.0.2.10');
    }

    public function test_sync_deletes_only_records_tagged_for_this_domain(): void
    {
        $domain = $this->domain();
        $this->fakeCloudflare([
            ['id' => 'stale', 'type' => 'A', 'name' => 'old.example.test', 'content' => '192.0.2.5', 'ttl' => 3600, 'comment' => 'spikster:'.$domain->domain_id.':99'],
            ['id' => 'foreign', 'type' => 'A', 'name' => 'other.example.test', 'content' => '192.0.2.6', 'ttl' => 3600, 'comment' => ''],
        ]);

        $result = $this->service()->sync($domain);

        $this->assertSame(1, $result['deleted']);

        $deletes = Http::recorded()->filter(fn (array $call) => $call[0]->method() === 'DELETE');
        $this->assertSame(1, $deletes->count());
        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE'
            && str_ends_with($request->url(), '/stale'));
    }

    public function test_unsupported_types_are_skipped(): void
    {
        $domain = $this->domain();
        $this->record($domain, '@', 'SOA', 'ns1.example.test hostmaster.example.test 1');
        $this->fakeCloudflare();

        $result = $this->service()->sync($domain);

        $this->assertSame(1, $result['skipped']);
        $this->assertSame('skipped', $result['changes'][0]['action']);
    }

    public function test_missing_cloudflare_token_is_reported(): void
    {
        config()->set('services.cloudflare.api_token', null);
        $domain = $this->domain();

        $this->expectException(RuntimeException::class);

        $this->service()->preview($domain);
    }
}
