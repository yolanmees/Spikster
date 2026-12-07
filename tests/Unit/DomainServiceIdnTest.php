<?php

namespace Tests\Unit;

use App\Models\Domain;
use App\Models\Server;
use App\Services\DomainService;
use Tests\TestCase;

class DomainServiceIdnTest extends TestCase
{
    public function test_created_domain_stores_punycode_and_displays_unicode(): void
    {
        $server = Server::factory()->create();

        $domain = (new DomainService)->createDomain([
            'domain' => 'münchen.de',
            'server_id' => $server->server_id,
        ]);

        $this->assertSame('xn--mnchen-3ya.de', $domain->domain);
        $this->assertSame('münchen.de', $domain->display_domain);
        $this->assertDatabaseHas('domains', [
            'domain_id' => $domain->domain_id,
            'domain' => 'xn--mnchen-3ya.de',
        ]);
    }

    public function test_updated_domain_stores_punycode(): void
    {
        $server = Server::factory()->create();
        $domain = (new DomainService)->createDomain([
            'domain' => 'old.example',
            'server_id' => $server->server_id,
        ]);

        $updated = (new DomainService)->updateDomain($domain, ['domain' => '例え.テスト']);

        $this->assertSame('xn--r8jz45g.xn--zckzah', $updated->domain);
        $this->assertSame('例え.テスト', $updated->display_domain);
    }

    public function test_existing_domain_without_a_new_name_keeps_its_value(): void
    {
        $server = Server::factory()->create();
        $domain = Domain::factory()->create([
            'domain' => 'unchanged.example',
            'server_id' => $server->server_id,
        ]);

        $updated = (new DomainService)->updateDomain($domain, ['purpose' => DomainService::PURPOSE_DNS]);

        $this->assertSame('unchanged.example', $updated->domain);
    }
}
