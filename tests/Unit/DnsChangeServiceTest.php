<?php

namespace Tests\Unit;

use App\Models\DnsChange;
use App\Models\DnsRecord;
use App\Models\Domain;
use App\Models\Site;
use App\Services\DnsChangeService;
use App\Services\DnsConflictService;
use App\Services\DnsService;
use RuntimeException;
use Tests\TestCase;

class DnsChangeServiceTest extends TestCase
{
    private function makeDomain(): Domain
    {
        return Domain::factory()->forSite(Site::factory()->create())->create();
    }

    private function makeRecord(Domain $domain, string $value = '192.0.2.10', string $zone = 'www'): DnsRecord
    {
        return $domain->dnsRecords()->create([
            'site_id' => $domain->site_id,
            'zone' => $zone,
            'type' => 'A',
            'value' => $value,
            'ttl' => 3600,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(DnsRecord $record): array
    {
        return [
            'zone' => $record->zone,
            'type' => $record->type,
            'value' => $record->value,
            'ttl' => (int) $record->ttl,
            'priority' => $record->priority,
        ];
    }

    private function service(DnsService $dns): DnsChangeService
    {
        return new DnsChangeService($dns, new DnsConflictService);
    }

    public function test_rollback_of_create_removes_the_record(): void
    {
        $domain = $this->makeDomain();
        $record = $this->makeRecord($domain);
        $after = $this->snapshot($record);

        $dns = $this->createMock(DnsService::class);
        $dns->expects($this->once())->method('deleteRecord')
            ->with($domain->domain, 'www', 'A', '192.0.2.10')
            ->willReturn('{"code":0}');

        $change = DnsChange::create([
            'domain_id' => $domain->domain_id,
            'dns_record_id' => $record->id,
            'action' => 'create',
            'before' => null,
            'after' => $after,
        ]);

        $this->assertTrue($this->service($dns)->rollback($domain, $change));
        $this->assertSoftDeleted('dns_records', ['id' => $record->id]);
        $this->assertDatabaseHas('dns_changes', [
            'domain_id' => $domain->domain_id,
            'dns_record_id' => $record->id,
            'action' => 'rollback',
        ]);
    }

    public function test_rollback_of_delete_restores_the_record(): void
    {
        $domain = $this->makeDomain();
        $record = $this->makeRecord($domain);
        $before = $this->snapshot($record);
        $record->delete();

        $dns = $this->createMock(DnsService::class);
        $dns->expects($this->once())->method('addRecord')
            ->with($domain->domain, 'www', 'A', '192.0.2.10', 3600)
            ->willReturn('{"code":0}');

        $change = DnsChange::create([
            'domain_id' => $domain->domain_id,
            'dns_record_id' => $record->id,
            'action' => 'delete',
            'before' => $before,
            'after' => null,
        ]);

        $this->assertTrue($this->service($dns)->rollback($domain, $change));
        $restored = DnsRecord::withTrashed()->findOrFail($record->id);
        $this->assertNull($restored->deleted_at);
        $this->assertSame('192.0.2.10', $restored->value);
    }

    public function test_rollback_of_update_restores_old_values(): void
    {
        $domain = $this->makeDomain();
        $record = $this->makeRecord($domain, '192.0.2.99');
        $before = [
            'zone' => 'www',
            'type' => 'A',
            'value' => '192.0.2.10',
            'ttl' => 7200,
            'priority' => null,
        ];
        $after = $this->snapshot($record);

        $addCalls = [];
        $dns = $this->createMock(DnsService::class);
        $dns->expects($this->once())
            ->method('deleteRecord')
            ->with($domain->domain, 'www', 'A', '192.0.2.99')
            ->willReturn('{"code":0}');
        $dns->expects($this->once())
            ->method('addRecord')
            ->willReturnCallback(function (...$args) use (&$addCalls) {
                $addCalls[] = $args;

                return '{"code":0}';
            });

        $change = DnsChange::create([
            'domain_id' => $domain->domain_id,
            'dns_record_id' => $record->id,
            'action' => 'update',
            'before' => $before,
            'after' => $after,
        ]);

        $this->assertTrue($this->service($dns)->rollback($domain, $change));
        $this->assertSame([$domain->domain, 'www', 'A', '192.0.2.10', 7200], $addCalls[0]);
        $this->assertDatabaseHas('dns_records', [
            'id' => $record->id,
            'value' => '192.0.2.10',
            'ttl' => 7200,
        ]);
    }

    public function test_only_the_latest_change_can_be_rolled_back(): void
    {
        $domain = $this->makeDomain();
        $record = $this->makeRecord($domain);
        $after = $this->snapshot($record);

        $dns = $this->createMock(DnsService::class);
        $dns->expects($this->never())->method('deleteRecord');
        $dns->expects($this->never())->method('addRecord');

        $old = DnsChange::create([
            'domain_id' => $domain->domain_id,
            'dns_record_id' => $record->id,
            'action' => 'create',
            'before' => null,
            'after' => $after,
        ]);
        DnsChange::create([
            'domain_id' => $domain->domain_id,
            'dns_record_id' => $record->id,
            'action' => 'update',
            'before' => $after,
            'after' => $after,
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Only the latest DNS change can be rolled back.');

        $this->service($dns)->rollback($domain, $old);
    }

    public function test_conflicting_record_blocks_a_rollback(): void
    {
        $domain = $this->makeDomain();
        $record = $this->makeRecord($domain);
        $this->makeRecord($domain, '192.0.2.10');

        $dns = $this->createMock(DnsService::class);
        $dns->expects($this->never())->method('deleteRecord');
        $dns->expects($this->never())->method('addRecord');

        $change = DnsChange::create([
            'domain_id' => $domain->domain_id,
            'dns_record_id' => $record->id,
            'action' => 'delete',
            'before' => $this->snapshot($record),
            'after' => null,
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('A duplicate A record already exists for www.');

        $this->service($dns)->rollback($domain, $change);
    }

    public function test_database_is_not_changed_when_the_zone_rejects_the_rollback(): void
    {
        $domain = $this->makeDomain();
        $record = $this->makeRecord($domain);

        $dns = $this->createMock(DnsService::class);
        $dns->expects($this->once())->method('deleteRecord')
            ->willReturn('{"code":1,"message":"zone test failed"}');

        $change = DnsChange::create([
            'domain_id' => $domain->domain_id,
            'dns_record_id' => $record->id,
            'action' => 'create',
            'before' => null,
            'after' => $this->snapshot($record),
        ]);

        try {
            $this->service($dns)->rollback($domain, $change);
            $this->fail('The rollback should have failed.');
        } catch (RuntimeException $e) {
            $this->assertSame('zone test failed', $e->getMessage());
        }

        $this->assertDatabaseHas('dns_records', ['id' => $record->id, 'deleted_at' => null]);
        $this->assertDatabaseMissing('dns_changes', [
            'dns_record_id' => $record->id,
            'action' => 'rollback',
        ]);
    }

    public function test_recent_changes_marks_only_the_latest_change_as_rollbackable(): void
    {
        $domain = $this->makeDomain();
        $record = $this->makeRecord($domain);
        $after = $this->snapshot($record);

        $old = DnsChange::create([
            'domain_id' => $domain->domain_id,
            'dns_record_id' => $record->id,
            'action' => 'create',
            'before' => null,
            'after' => $after,
        ]);
        $latest = DnsChange::create([
            'domain_id' => $domain->domain_id,
            'dns_record_id' => $record->id,
            'action' => 'update',
            'before' => $after,
            'after' => $after,
        ]);

        $dns = $this->createMock(DnsService::class);
        $changes = $this->service($dns)->recentChanges($domain)->keyBy('id');

        $this->assertFalse((bool) $changes->get($old->id)->can_rollback);
        $this->assertTrue((bool) $changes->get($latest->id)->can_rollback);
    }
}
