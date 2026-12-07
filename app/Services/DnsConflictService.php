<?php

namespace App\Services;

/**
 * Finds DNS record conflicts before a record is published to the zone file.
 */
class DnsConflictService
{
    /**
     * @param  array<int, array<string, mixed>>  $existing  Records already stored for the zone
     */
    public function findConflict(
        array $existing,
        string $name,
        string $type,
        string $value,
        string $domain,
        int|string|null $excludeId = null
    ): ?string {
        $newName = $this->normalizeName($name, $domain);
        $newType = strtoupper(trim($type));

        foreach ($existing as $record) {
            if ($excludeId !== null && (string) ($record['id'] ?? '') === (string) $excludeId) {
                continue;
            }

            $recordName = $this->normalizeName((string) ($record['zone'] ?? ''), $domain);
            $recordType = strtoupper(trim((string) ($record['type'] ?? '')));

            if ($recordName !== $newName) {
                continue;
            }

            if ($recordType === $newType && (string) ($record['value'] ?? '') === $value) {
                return "A duplicate {$newType} record already exists for {$name}.";
            }

            if ($recordType === 'CNAME' || $newType === 'CNAME') {
                return "A CNAME record cannot share a name with other records for {$name}.";
            }
        }

        if (in_array($newType, ['NS', 'DS', 'SRV'], true)) {
            foreach ($existing as $record) {
                if ($excludeId !== null && (string) ($record['id'] ?? '') === (string) $excludeId) {
                    continue;
                }

                $recordName = $this->normalizeName((string) ($record['zone'] ?? ''), $domain);
                if ($recordName !== $newName) {
                    continue;
                }

                $recordType = strtoupper(trim((string) ($record['type'] ?? '')));
                if (in_array($recordType, ['A', 'AAAA', 'CNAME'], true)) {
                    return "A {$newType} record cannot share a name with an address record for {$name}.";
                }
            }
        }

        if ($newType === 'CNAME' && $newName === '@') {
            return 'A CNAME record cannot be set at the zone apex.';
        }

        if ($newType === 'CNAME' && $this->normalizeName($value, $domain) === $newName) {
            return 'A CNAME record cannot point to itself.';
        }

        return null;
    }

    /**
     * Compare short names, apex names and fully qualified names as one name.
     */
    private function normalizeName(string $name, string $domain): string
    {
        $name = strtolower(trim($name));
        $name = rtrim($name, '.');
        $domain = strtolower(trim($domain));
        $domain = rtrim($domain, '.');

        if ($name === '' || $name === '@' || $name === $domain) {
            return '@';
        }

        $suffix = '.'.$domain;
        if (str_ends_with($name, $suffix)) {
            return substr($name, 0, -strlen($suffix));
        }

        return $name;
    }
}
