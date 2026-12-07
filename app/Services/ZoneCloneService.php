<?php

namespace App\Services;

use App\Models\Domain;
use InvalidArgumentException;

/**
 * Copies the records of one DNS zone to another domain.
 *
 * The clone uses the same conflict checks and rollback path as zone templates,
 * so a clone never overwrites records that already exist on the target zone.
 */
class ZoneCloneService
{
    public function __construct(
        private readonly ZoneTemplateService $templates,
        private readonly ZoneTemplateApplyService $applies,
        private readonly DomainService $domains
    ) {}

    /**
     * @return array{cloned: int, default_ttl: int}
     */
    public function clone(Domain $source, Domain $target): array
    {
        if ($source->domain_id === $target->domain_id) {
            throw new InvalidArgumentException('Choose another target domain.');
        }

        $snapshot = $this->templates->snapshot($source);
        if ($snapshot['records'] === []) {
            throw new InvalidArgumentException('This zone has no records to clone.');
        }

        $conflicts = $this->applies->conflictsForRecords($target, $snapshot['records']);
        if ($conflicts !== []) {
            throw new InvalidArgumentException('DNS record conflict: '.implode(', ', $conflicts));
        }

        $cloned = $this->applies->applyRecords($target, $snapshot['records'], $snapshot['default_ttl']);

        $this->domains->updateDefaultTtl($target, $snapshot['default_ttl']);

        return [
            'cloned' => $cloned,
            'default_ttl' => $snapshot['default_ttl'],
        ];
    }
}
