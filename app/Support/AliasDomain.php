<?php

namespace App\Support;

/**
 * Normalizes and validates the host names used as site aliases.
 *
 * A wildcard alias covers one label below the given domain, for example
 * "*.example.com". Nginx only accepts a wildcard in the leftmost label.
 */
final class AliasDomain
{
    private const HOST_PATTERN = '/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$/';

    private const WILDCARD_PATTERN = '/^\*\.(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/';

    /**
     * Return the lowercase form of a valid alias, or null when it is not valid.
     */
    public static function normalize(string $domain): ?string
    {
        $domain = strtolower(trim($domain));

        if ($domain === '' || strlen($domain) > 253) {
            return null;
        }

        if (str_starts_with($domain, '*.')) {
            return preg_match(self::WILDCARD_PATTERN, $domain) === 1 ? $domain : null;
        }

        return preg_match(self::HOST_PATTERN, $domain) === 1 ? $domain : null;
    }

    public static function isWildcard(string $domain): bool
    {
        return str_starts_with(strtolower(trim($domain)), '*.');
    }
}
