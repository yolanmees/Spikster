<?php

namespace Tests\Unit;

use App\Models\Domain;
use App\Models\EmailAccount;
use App\Models\Server;
use App\Models\Site;
use App\Services\GlobalSearchService;
use Tests\TestCase;

class GlobalSearchServiceTest extends TestCase
{
    public function test_short_query_returns_no_results(): void
    {
        $site = Site::factory()->create(['domain' => 'alpha.example']);

        $results = (new GlobalSearchService)->search('a');

        $this->assertSame(['sites' => [], 'domains' => [], 'mailboxes' => [], 'servers' => []], $results);
        $this->assertNotEmpty($site->fresh());
    }

    public function test_search_finds_sites_domains_mailboxes_and_servers(): void
    {
        $server = Server::factory()->create(['name' => 'Alpha Server', 'ip' => '192.0.2.10']);
        $site = Site::factory()->create([
            'domain' => 'alpha.example',
            'username' => 'alphauser',
            'server_id' => $server->id,
        ]);
        $domain = Domain::factory()->forSite($site)->create(['domain' => 'mail.alpha.example']);
        EmailAccount::create([
            'site_id' => $site->id,
            'email' => 'alpha@alpha.example',
            'password' => 'secret',
        ]);

        $results = (new GlobalSearchService)->search('ALPHA');

        $this->assertSame('alpha.example', $results['sites'][0]['label']);
        $this->assertSame('alphauser', $results['sites'][0]['detail']);
        $this->assertSame(route('site.edit', $site->site_id), $results['sites'][0]['url']);
        $this->assertSame('mail.alpha.example', $results['domains'][0]['label']);
        $this->assertSame(route('domain.show', $domain->domain_id), $results['domains'][0]['url']);
        $this->assertSame('alpha@alpha.example', $results['mailboxes'][0]['label']);
        $this->assertSame(route('email.index', $site->site_id), $results['mailboxes'][0]['url']);
        $this->assertSame('Alpha Server', $results['servers'][0]['label']);
        $this->assertSame('192.0.2.10', $results['servers'][0]['detail']);
    }

    public function test_search_matches_site_username_and_server_ip(): void
    {
        $server = Server::factory()->create(['name' => 'Main Box', 'ip' => '198.51.100.7']);
        Site::factory()->create(['domain' => 'other.example', 'username' => 'specialuser', 'server_id' => $server->id]);

        $byUser = (new GlobalSearchService)->search('specialuser');
        $byIp = (new GlobalSearchService)->search('198.51.100');

        $this->assertCount(1, $byUser['sites']);
        $this->assertSame('other.example', $byUser['sites'][0]['label']);
        $this->assertCount(1, $byIp['servers']);
        $this->assertSame('Main Box', $byIp['servers'][0]['label']);
    }

    public function test_each_group_is_limited(): void
    {
        for ($i = 1; $i <= 6; $i++) {
            Site::factory()->create(['domain' => "alpha{$i}.example", 'username' => "user{$i}"]);
            Domain::factory()->create(['domain' => "beta{$i}.example"]);
            Server::factory()->create(['name' => "Gamma {$i}"]);
        }

        $results = (new GlobalSearchService)->search('alpha');

        $this->assertCount(GlobalSearchService::LIMIT, $results['sites']);
        $this->assertSame('alpha1.example', $results['sites'][0]['label']);
    }

    public function test_like_wildcards_are_not_searchable(): void
    {
        Site::factory()->create(['domain' => 'alpha.example']);

        $service = new GlobalSearchService;

        $this->assertCount(0, $service->search('%')['sites']);
        $this->assertCount(0, $service->search('_')['sites']);
        $this->assertCount(1, $service->search('alpha')['sites']);
    }

    public function test_soft_deleted_domains_are_not_returned(): void
    {
        $domain = Domain::factory()->create(['domain' => 'alpha.example']);
        $domain->delete();

        $results = (new GlobalSearchService)->search('alpha.example');

        $this->assertCount(0, $results['domains']);
    }
}
