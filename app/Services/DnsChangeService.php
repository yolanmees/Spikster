<?php

namespace App\Services;

use App\Models\DnsChange;
use App\Models\DnsRecord;
use App\Models\Domain;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Records DNS record changes so the last change on a record can be undone.
 *
 * The zone file is updated before the database. A rollback follows the same
 * order and refuses to run when another change was made to the record after
 * the stored snapshot.
 */
class DnsChangeService
{
    public const ACTIONS = ['create', 'update', 'delete', 'rollback'];

    public function __construct(
        protected DnsService $dnsService,
        protected DnsConflictService $conflictService
    ) {}

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(Domain $domain, string $action, int $recordId, ?array $before, ?array $after): DnsChange
    {
        if (! in_array($action, self::ACTIONS, true)) {
            throw new RuntimeException('Unsupported DNS change action: '.$action);
        }

        return DnsChange::create([
            'domain_id' => $domain->domain_id,
            'dns_record_id' => $recordId,
            'action' => $action,
            'before' => $before,
            'after' => $after,
        ]);
    }

    /**
     * Latest change per record, with a flag telling the UI if it can be undone.
     */
    /** @return Collection<int, mixed> */
    public function recentChanges(Domain $domain, int $limit = 10): Collection
    {
        $latestIds = DnsChange::query()
            ->where('domain_id', $domain->domain_id)
            ->selectRaw('MAX(id) as id')
            ->groupBy('dns_record_id')
            ->pluck('id');

        return DnsChange::query()
            ->where('domain_id', $domain->domain_id)
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(function (DnsChange $change) use ($latestIds) {
                $change->setAttribute('can_rollback', $latestIds->contains($change->id));

                return $change;
            });
    }

    public function rollback(Domain $domain, DnsChange $change): bool
    {
        if ($change->domain_id !== $domain->domain_id) {
            throw new RuntimeException('This DNS change belongs to another domain.');
        }

        if ($change->action === 'rollback') {
            throw new RuntimeException('A rollback cannot be rolled back again.');
        }

        $latest = DnsChange::query()
            ->where('domain_id', $domain->domain_id)
            ->where('dns_record_id', $change->dns_record_id)
            ->latest('id')
            ->first();

        if (! $latest || $latest->id !== $change->id) {
            throw new RuntimeException('Only the latest DNS change can be rolled back.');
        }

        $before = is_array($change->before) ? $change->before : [];
        $after = is_array($change->after) ? $change->after : [];

        if (! $before && ! $after) {
            throw new RuntimeException('This DNS change has no record data to restore.');
        }

        $restoresOld = $change->action === 'delete' || $change->action === 'update';

        if ($restoresOld && $before) {
            $conflict = $this->conflictService->findConflict(
                $this->existingRecords($domain, (int) $change->dns_record_id),
                (string) ($before['zone'] ?? ''),
                (string) ($before['type'] ?? ''),
                (string) ($before['value'] ?? ''),
                $domain->domain,
                $change->dns_record_id
            );

            if ($conflict) {
                throw new RuntimeException($conflict);
            }
        }

        $removesCurrent = $change->action === 'create' || $change->action === 'update';

        if ($removesCurrent && $after) {
            $this->runZone(fn () => $this->dnsService->deleteRecord(
                $domain->domain,
                (string) ($after['zone'] ?? ''),
                (string) ($after['type'] ?? ''),
                (string) ($after['value'] ?? '')
            ));
        }

        if ($restoresOld && $before) {
            try {
                $this->runZone(fn () => $this->dnsService->addRecord(
                    $domain->domain,
                    (string) ($before['zone'] ?? ''),
                    (string) ($before['type'] ?? ''),
                    (string) ($before['value'] ?? ''),
                    (int) ($before['ttl'] ?? 3600)
                ));
            } catch (\Throwable $e) {
                if ($change->action === 'update' && $after) {
                    // Keep the zone in sync with the database that stays as is.
                    try {
                        $this->dnsService->addRecord(
                            $domain->domain,
                            (string) ($after['zone'] ?? ''),
                            (string) ($after['type'] ?? ''),
                            (string) ($after['value'] ?? ''),
                            (int) ($after['ttl'] ?? 3600)
                        );
                    } catch (\Throwable) {
                        // The original error is the useful one for the user.
                    }
                }

                throw $e;
            }
        }

        $recordId = (int) $change->dns_record_id;

        if ($change->action === 'create') {
            $record = DnsRecord::find($recordId);
            if (! $record) {
                throw new RuntimeException('The DNS record no longer exists.');
            }
            $record->delete();
        } elseif ($change->action === 'delete') {
            $record = DnsRecord::withTrashed()->find($recordId);
            if (! $record) {
                throw new RuntimeException('The DNS record no longer exists.');
            }
            $record->restore();
            $record->fill($before)->save();
        } else {
            $record = DnsRecord::find($recordId);
            if (! $record) {
                throw new RuntimeException('The DNS record no longer exists.');
            }
            $record->fill($before)->save();
        }

        $this->record($domain, 'rollback', $recordId, $after ?: null, $before ?: null);

        return true;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function existingRecords(Domain $domain, int $excludeId): array
    {
        return DnsRecord::query()
            ->where('domain_id', $domain->domain_id)
            ->where('id', '!=', $excludeId)
            ->get(['id', 'zone', 'type', 'value'])
            ->toArray();
    }

    private function runZone(callable $operation): void
    {
        $result = $operation();

        if (! is_string($result)) {
            return;
        }

        $decoded = json_decode($result, true);
        if (is_array($decoded) && (int) ($decoded['code'] ?? 0) !== 0) {
            throw new RuntimeException((string) ($decoded['message'] ?? 'DNS zone update failed.'));
        }
    }
}
