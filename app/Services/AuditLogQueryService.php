<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Builder;

/**
 * Shared filter builder for the audit trail viewer and the CSV export.
 *
 * @phpstan-type Filters array{
 *     search?: string|null,
 *     eventType?: string|null,
 *     severity?: string|null,
 *     userId?: int|string|null,
 *     dateFrom?: string|null,
 *     dateTo?: string|null
 * }
 */
class AuditLogQueryService
{
    /**
     * Build the filtered audit log query.
     *
     * @param  Filters  $filters
     * @return Builder<AuditLog>
     */
    public function query(array $filters): Builder
    {
        $query = AuditLog::with('user')->orderByDesc('created_at');

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('description', 'like', '%'.$search.'%')
                    ->orWhere('ip_address', 'like', '%'.$search.'%');
            });
        }

        $eventType = trim((string) ($filters['eventType'] ?? ''));
        if ($eventType !== '') {
            $query->where('event_type', $eventType);
        }

        $severity = trim((string) ($filters['severity'] ?? ''));
        if ($severity !== '') {
            $query->where('severity', $severity);
        }

        $userId = $filters['userId'] ?? null;
        if ($userId !== null && $userId !== '') {
            $query->where('user_id', (int) $userId);
        }

        $dateFrom = trim((string) ($filters['dateFrom'] ?? ''));
        if ($dateFrom !== '') {
            $query->where('created_at', '>=', $dateFrom);
        }

        $dateTo = trim((string) ($filters['dateTo'] ?? ''));
        if ($dateTo !== '') {
            $query->where('created_at', '<=', $dateTo.' 23:59:59');
        }

        return $query;
    }
}
