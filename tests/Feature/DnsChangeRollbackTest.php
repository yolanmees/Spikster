<?php

namespace Tests\Feature;

use App\Models\DnsChange;
use App\Models\DnsRecord;
use App\Models\Domain;
use App\Models\Site;
use App\Models\User;
use App\Services\DnsService;
use Tests\TestCase;

class DnsChangeRollbackTest extends TestCase
{
    public function test_creating_and_deleting_a_record_writes_history(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();

        $dns = $this->createMock(DnsService::class);
        $dns->expects($this->once())->method('addRecord')->willReturn('{"code":0}');
        $dns->expects($this->once())->method('deleteRecord')->willReturn('{"code":0}');
        $dns->method('getDsRecords')->willReturn([]);
        $this->app->instance(DnsService::class, $dns);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('domain.dns.create', $domain->domain_id), [
                'zone' => 'www',
                'type' => 'A',
                'value' => '192.0.2.10',
                'ttl' => 3600,
            ])
            ->assertRedirect(route('domain.show', $domain->domain_id));

        $record = DnsRecord::where('domain_id', $domain->domain_id)->firstOrFail();

        $this->assertDatabaseHas('dns_changes', [
            'domain_id' => $domain->domain_id,
            'dns_record_id' => $record->id,
            'action' => 'create',
        ]);

        $this->actingAs($user)
            ->delete(route('domain.dns.delete', [$domain->domain_id, $record->id]))
            ->assertRedirect(route('domain.show', $domain->domain_id));

        $this->assertDatabaseHas('dns_changes', [
            'domain_id' => $domain->domain_id,
            'dns_record_id' => $record->id,
            'action' => 'delete',
        ]);
    }

    public function test_the_latest_dns_change_can_be_rolled_back_from_the_panel(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();
        $record = $domain->dnsRecords()->create([
            'site_id' => $domain->site_id,
            'zone' => 'www',
            'type' => 'A',
            'value' => '192.0.2.10',
            'ttl' => 3600,
        ]);
        $change = DnsChange::create([
            'domain_id' => $domain->domain_id,
            'dns_record_id' => $record->id,
            'action' => 'create',
            'before' => null,
            'after' => [
                'zone' => 'www',
                'type' => 'A',
                'value' => '192.0.2.10',
                'ttl' => 3600,
                'priority' => null,
            ],
        ]);

        $dns = $this->createMock(DnsService::class);
        $dns->expects($this->once())->method('deleteRecord')
            ->with($domain->domain, 'www', 'A', '192.0.2.10')
            ->willReturn('{"code":0}');
        $this->app->instance(DnsService::class, $dns);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.changes.rollback', [$domain->domain_id, $change->id]))
            ->assertRedirect(route('domain.show', $domain->domain_id));

        $this->assertSoftDeleted('dns_records', ['id' => $record->id]);
        $this->assertDatabaseHas('dns_changes', [
            'dns_record_id' => $record->id,
            'action' => 'rollback',
        ]);
    }

    public function test_a_change_from_another_domain_cannot_be_rolled_back(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();
        $other = Domain::factory()->forSite(Site::factory()->create())->create();
        $record = $other->dnsRecords()->create([
            'site_id' => $other->site_id,
            'zone' => 'www',
            'type' => 'A',
            'value' => '192.0.2.10',
            'ttl' => 3600,
        ]);
        $change = DnsChange::create([
            'domain_id' => $other->domain_id,
            'dns_record_id' => $record->id,
            'action' => 'create',
            'before' => null,
            'after' => [
                'zone' => 'www',
                'type' => 'A',
                'value' => '192.0.2.10',
                'ttl' => 3600,
                'priority' => null,
            ],
        ]);

        $dns = $this->createMock(DnsService::class);
        $dns->expects($this->never())->method('deleteRecord');
        $this->app->instance(DnsService::class, $dns);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.changes.rollback', [$domain->domain_id, $change->id]))
            ->assertNotFound();

        $this->assertDatabaseHas('dns_records', ['id' => $record->id, 'deleted_at' => null]);
    }
}
