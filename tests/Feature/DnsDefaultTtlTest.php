<?php

namespace Tests\Feature;

use App\Models\Domain;
use App\Models\Site;
use App\Models\User;
use App\Services\DnsService;
use Tests\TestCase;

class DnsDefaultTtlTest extends TestCase
{
    public function test_zone_default_ttl_can_be_saved_and_cleared(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('domain.ttl.update', $domain->domain_id), ['default_ttl' => 7200])
            ->assertRedirect(route('domain.show', $domain->domain_id));

        $this->assertSame(7200, $domain->fresh()->default_ttl);

        $this->actingAs($user)
            ->put(route('domain.ttl.update', $domain->domain_id), ['default_ttl' => ''])
            ->assertRedirect(route('domain.show', $domain->domain_id));

        $this->assertNull($domain->fresh()->default_ttl);
    }

    public function test_zone_default_ttl_is_validated(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();

        $this->actingAs(User::factory()->create())
            ->put(route('domain.ttl.update', $domain->domain_id), ['default_ttl' => 30])
            ->assertSessionHasErrors('default_ttl');

        $this->assertNull($domain->fresh()->default_ttl);
    }

    public function test_new_record_without_ttl_uses_zone_default(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create(['default_ttl' => 7200]);

        $dnsService = $this->createMock(DnsService::class);
        $dnsService->expects($this->once())
            ->method('addRecord')
            ->with($domain->domain, 'www', 'A', '192.0.2.10', 7200)
            ->willReturn('{"code":0}');
        $this->app->instance(DnsService::class, $dnsService);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.create', $domain->domain_id), [
                'zone' => 'www',
                'type' => 'A',
                'value' => '192.0.2.10',
            ])
            ->assertRedirect(route('domain.show', $domain->domain_id));

        $this->assertDatabaseHas('dns_records', [
            'domain_id' => $domain->domain_id,
            'zone' => 'www',
            'ttl' => 7200,
        ]);
    }

    public function test_new_record_ttl_overrides_zone_default(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create(['default_ttl' => 7200]);

        $dnsService = $this->createMock(DnsService::class);
        $dnsService->expects($this->once())
            ->method('addRecord')
            ->with($domain->domain, 'mail', 'A', '192.0.2.20', 600)
            ->willReturn('{"code":0}');
        $this->app->instance(DnsService::class, $dnsService);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.create', $domain->domain_id), [
                'zone' => 'mail',
                'type' => 'A',
                'value' => '192.0.2.20',
                'ttl' => 600,
            ])
            ->assertRedirect(route('domain.show', $domain->domain_id));

        $this->assertDatabaseHas('dns_records', [
            'domain_id' => $domain->domain_id,
            'zone' => 'mail',
            'ttl' => 600,
        ]);
    }

    public function test_record_update_without_ttl_uses_zone_default(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create(['default_ttl' => 7200]);
        $record = $domain->dnsRecords()->create([
            'site_id' => $domain->site_id,
            'zone' => 'www',
            'type' => 'A',
            'value' => '192.0.2.10',
            'ttl' => 600,
        ]);

        $dnsService = $this->createMock(DnsService::class);
        $dnsService->expects($this->once())
            ->method('deleteRecord')
            ->with($domain->domain, 'www', 'A', '192.0.2.10')
            ->willReturn('{"code":0}');
        $dnsService->expects($this->once())
            ->method('addRecord')
            ->with($domain->domain, 'www', 'A', '192.0.2.11', 7200)
            ->willReturn('{"code":0}');
        $this->app->instance(DnsService::class, $dnsService);

        $this->actingAs(User::factory()->create())
            ->put(route('domain.dns.update', [$domain->domain_id, $record->id]), [
                'zone' => 'www',
                'type' => 'A',
                'value' => '192.0.2.11',
            ])
            ->assertRedirect(route('domain.show', $domain->domain_id));

        $this->assertSame(7200, $record->fresh()->ttl);
    }

    public function test_domain_page_shows_zone_default_ttl(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create(['default_ttl' => 7200]);

        $this->actingAs(User::factory()->create())
            ->get(route('domain.show', $domain->domain_id))
            ->assertOk()
            ->assertSee('Default TTL')
            ->assertSee('7200s');
    }
}
