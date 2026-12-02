<?php

namespace Tests\Feature;

use App\Models\DnsRecord;
use App\Models\Domain;
use App\Models\Site;
use App\Models\User;
use App\Services\DnsService;
use Tests\TestCase;

class DnsConflictTest extends TestCase
{
    public function test_duplicate_record_is_not_published(): void
    {
        $domain = $this->domainWithSite();
        $this->record($domain, 'www', 'A', '192.0.2.10');

        $dnsService = $this->createMock(DnsService::class);
        $dnsService->expects($this->never())->method('addRecord');
        $this->app->instance(DnsService::class, $dnsService);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.create', $domain->domain_id), [
                'zone' => 'www.example.com.',
                'type' => 'A',
                'value' => '192.0.2.10',
                'ttl' => 3600,
            ])
            ->assertRedirect(route('domain.show', $domain->domain_id))
            ->assertSessionHas('error');

        $this->assertSame(1, DnsRecord::where('domain_id', $domain->domain_id)->count());
    }

    public function test_cname_clash_is_not_published(): void
    {
        $domain = $this->domainWithSite();
        $this->record($domain, 'www', 'A', '192.0.2.10');

        $dnsService = $this->createMock(DnsService::class);
        $dnsService->expects($this->never())->method('addRecord');
        $this->app->instance(DnsService::class, $dnsService);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.create', $domain->domain_id), [
                'zone' => 'www',
                'type' => 'CNAME',
                'value' => 'app.example.com.',
                'ttl' => 3600,
            ])
            ->assertRedirect(route('domain.show', $domain->domain_id))
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('dns_records', [
            'domain_id' => $domain->domain_id,
            'zone' => 'www',
            'type' => 'CNAME',
        ]);
    }

    public function test_update_into_duplicate_is_not_published(): void
    {
        $domain = $this->domainWithSite();
        $first = $this->record($domain, 'www', 'A', '192.0.2.10');
        $this->record($domain, 'www', 'A', '192.0.2.11');

        $dnsService = $this->createMock(DnsService::class);
        $dnsService->expects($this->never())->method('deleteRecord');
        $dnsService->expects($this->never())->method('addRecord');
        $this->app->instance(DnsService::class, $dnsService);

        $this->actingAs(User::factory()->create())
            ->put(route('domain.dns.update', [$domain->domain_id, $first->id]), [
                'zone' => 'www',
                'type' => 'A',
                'value' => '192.0.2.11',
                'ttl' => 3600,
            ])
            ->assertRedirect(route('domain.show', $domain->domain_id))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('dns_records', ['id' => $first->id, 'value' => '192.0.2.10']);
    }

    public function test_update_into_cname_clash_is_not_published(): void
    {
        $domain = $this->domainWithSite();
        $first = $this->record($domain, 'www', 'A', '192.0.2.10');
        $this->record($domain, 'www', 'A', '192.0.2.11');

        $dnsService = $this->createMock(DnsService::class);
        $dnsService->expects($this->never())->method('deleteRecord');
        $dnsService->expects($this->never())->method('addRecord');
        $this->app->instance(DnsService::class, $dnsService);

        $this->actingAs(User::factory()->create())
            ->put(route('domain.dns.update', [$domain->domain_id, $first->id]), [
                'zone' => 'www',
                'type' => 'CNAME',
                'value' => 'app.example.com.',
                'ttl' => 3600,
            ])
            ->assertRedirect(route('domain.show', $domain->domain_id))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('dns_records', ['id' => $first->id, 'type' => 'A']);
    }

    public function test_valid_update_is_still_published(): void
    {
        $domain = $this->domainWithSite();
        $record = $this->record($domain, 'www', 'A', '192.0.2.10');

        $dnsService = $this->createMock(DnsService::class);
        $dnsService->expects($this->once())->method('deleteRecord');
        $dnsService->expects($this->once())->method('addRecord');
        $this->app->instance(DnsService::class, $dnsService);

        $this->actingAs(User::factory()->create())
            ->put(route('domain.dns.update', [$domain->domain_id, $record->id]), [
                'zone' => 'www',
                'type' => 'A',
                'value' => '192.0.2.11',
                'ttl' => 3600,
            ])
            ->assertRedirect(route('domain.show', $domain->domain_id))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('dns_records', ['id' => $record->id, 'value' => '192.0.2.11']);
    }

    private function domainWithSite(): Domain
    {
        return Domain::factory()->forSite(Site::factory()->create())->create(['domain' => 'example.com']);
    }

    private function record(Domain $domain, string $zone, string $type, string $value): DnsRecord
    {
        return DnsRecord::create([
            'domain_id' => $domain->domain_id,
            'site_id' => $domain->site_id,
            'ttl' => 3600,
            'zone' => $zone,
            'type' => $type,
            'value' => $value,
        ]);
    }
}
