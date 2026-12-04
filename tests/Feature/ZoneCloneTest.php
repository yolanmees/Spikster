<?php

namespace Tests\Feature;

use App\Models\DnsRecord;
use App\Models\Domain;
use App\Models\Site;
use App\Models\User;
use App\Services\DnsService;
use Tests\TestCase;

class ZoneCloneTest extends TestCase
{
    private function domain(string $name): Domain
    {
        return Domain::factory()->forSite(Site::factory()->create())->create(['domain' => $name]);
    }

    private function record(Domain $domain, string $name, string $value, int $ttl = 1800): DnsRecord
    {
        return DnsRecord::create([
            'domain_id' => $domain->domain_id,
            'site_id' => $domain->site_id,
            'ttl' => $ttl,
            'zone' => $name,
            'type' => 'A',
            'value' => $value,
        ]);
    }

    public function test_zone_page_shows_other_domains_as_clone_targets(): void
    {
        $source = $this->domain('source.example.com');
        $this->domain('target.example.com');

        $this->actingAs(User::factory()->create())
            ->get(route('domain.show', $source->domain_id))
            ->assertOk()
            ->assertSee('Clone zone')
            ->assertSee('target.example.com');
    }

    public function test_clones_records_and_default_ttl(): void
    {
        $source = $this->domain('source.example.com');
        $this->record($source, 'www', '192.0.2.10', 900);
        $this->record($source, 'api', '192.0.2.20');
        $source->update(['default_ttl' => 1200]);
        $target = $this->domain('target.example.com');

        $dnsService = $this->createMock(DnsService::class);
        $dnsService->expects($this->exactly(2))->method('addRecord');
        $this->app->instance(DnsService::class, $dnsService);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.clone', $source->domain_id), [
                'target_domain_id' => $target->domain_id,
            ])
            ->assertRedirect(route('domain.show', $source->domain_id))
            ->assertSessionHas('success', 'Cloned 2 DNS records to target.example.com.');

        $records = $target->dnsRecords()->get();
        $this->assertCount(2, $records);
        $this->assertSame(900, $records->firstWhere('zone', 'www')->ttl);
        $this->assertSame(1800, $records->firstWhere('zone', 'api')->ttl);
        $this->assertSame(1200, $target->fresh()->default_ttl);
        $this->assertCount(2, $source->dnsRecords()->get());
    }

    public function test_conflicting_records_stop_the_clone(): void
    {
        $source = $this->domain('source.example.com');
        $this->record($source, 'www', '192.0.2.10');
        $target = $this->domain('target.example.com');
        $this->record($target, 'www', '192.0.2.10');

        $dnsService = $this->createMock(DnsService::class);
        $dnsService->expects($this->never())->method('addRecord');
        $this->app->instance(DnsService::class, $dnsService);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.clone', $source->domain_id), [
                'target_domain_id' => $target->domain_id,
            ])
            ->assertRedirect(route('domain.show', $source->domain_id))
            ->assertSessionHasErrors('target_domain_id');

        $this->assertSame(1, $target->dnsRecords()->count());
    }

    public function test_empty_source_zone_is_rejected(): void
    {
        $source = $this->domain('source.example.com');
        $target = $this->domain('target.example.com');

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.clone', $source->domain_id), [
                'target_domain_id' => $target->domain_id,
            ])
            ->assertRedirect(route('domain.show', $source->domain_id))
            ->assertSessionHasErrors('target_domain_id');

        $this->assertSame(0, $target->dnsRecords()->count());
    }

    public function test_source_cannot_be_its_own_target(): void
    {
        $source = $this->domain('source.example.com');
        $this->record($source, 'www', '192.0.2.10');

        $dnsService = $this->createMock(DnsService::class);
        $dnsService->expects($this->never())->method('addRecord');
        $this->app->instance(DnsService::class, $dnsService);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.clone', $source->domain_id), [
                'target_domain_id' => $source->domain_id,
            ])
            ->assertRedirect(route('domain.show', $source->domain_id))
            ->assertSessionHasErrors('target_domain_id');
    }

    public function test_unknown_target_is_rejected(): void
    {
        $source = $this->domain('source.example.com');
        $this->record($source, 'www', '192.0.2.10');

        $this->actingAs(User::factory()->create())
            ->from(route('domain.show', $source->domain_id))
            ->post(route('domain.dns.clone', $source->domain_id), [
                'target_domain_id' => 'dom_missing',
            ])
            ->assertRedirect(route('domain.show', $source->domain_id))
            ->assertSessionHasErrors('target_domain_id');
    }
}
