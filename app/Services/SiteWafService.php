<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Keeps the per site request filter in sync with the nginx vhost.
 *
 * Only clean IP addresses and networks are sent to the daemon. The database
 * records the list after the daemon reports success, so a failed nginx test
 * never leaves the panel out of step with the live server.
 */
class SiteWafService
{
    public const MAX_ENTRIES = 50;

    public function __construct(protected DaemonService $daemon) {}

    /**
     * Trim, validate and deduplicate a list of IP addresses or networks.
     *
     * @param  array<int, mixed>  $entries
     * @return array<int, string>
     */
    public static function normalize(array $entries): array
    {
        $clean = [];
        $entryCount = 0;

        foreach ($entries as $entry) {
            $value = trim((string) $entry);

            if ($value === '') {
                continue;
            }

            $entryCount++;

            if (str_contains($value, '/')) {
                $parts = explode('/', $value, 2);
                $ip = $parts[0];
                $prefix = $parts[1] ?? '';

                if (! filter_var($ip, FILTER_VALIDATE_IP) || preg_match('/^\d+$/', $prefix) !== 1) {
                    throw new InvalidArgumentException('Invalid network: '.$value);
                }

                $bits = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? 32 : 128;
                if ((int) $prefix > $bits) {
                    throw new InvalidArgumentException('Invalid network prefix: '.$value);
                }

                $clean[] = self::networkAddress($ip, (int) $prefix).'/'.(int) $prefix;

                continue;
            }

            if (! filter_var($value, FILTER_VALIDATE_IP)) {
                throw new InvalidArgumentException('Invalid IP address: '.$value);
            }

            $clean[] = $value;
        }

        $clean = array_values(array_unique($clean));

        if ($entryCount > self::MAX_ENTRIES) {
            throw new InvalidArgumentException('Too many IP entries. The limit is '.self::MAX_ENTRIES.'.');
        }

        return $clean;
    }

    /**
     * Mask the host bits of an IP address so nginx sees a clean network.
     */
    private static function networkAddress(string $ip, int $prefix): string
    {
        $packed = inet_pton($ip);

        if ($packed === false) {
            throw new InvalidArgumentException('Invalid network: '.$ip);
        }

        $bytes = strlen($packed);
        $fullBytes = intdiv($prefix, 8);
        $remainingBits = $prefix % 8;
        $masked = '';

        for ($i = 0; $i < $bytes; $i++) {
            if ($i < $fullBytes) {
                $masked .= $packed[$i];

                continue;
            }

            if ($i === $fullBytes && $remainingBits > 0) {
                $masked .= chr(ord($packed[$i]) & (0xFF << (8 - $remainingBits) & 0xFF));

                continue;
            }

            $masked .= chr(0);
        }

        return (string) inet_ntop($masked);
    }

    /**
     * Save the request filter for a site and push it to the daemon.
     *
     * @param  array<int, mixed>  $entries
     */
    public function set(Site $site, array $entries): bool
    {
        if ($site->isPanel()) {
            throw new RuntimeException('Cannot change the request filter for the panel site');
        }

        $ips = array_values(self::normalize($entries));
        $previous = $site->waf_blocked_ips ?? [];

        try {
            $ok = $this->daemon->setSiteWafFilter($site->username, $ips);
        } catch (Throwable $e) {
            Log::error('SiteWafService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('SiteWafService: daemon rejected request filter change', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        $site->update(['waf_blocked_ips' => $ips]);
        AuditService::logUpdate($site, [
            'waf_blocked_ips' => $previous,
        ], 'Site request filter '.($ips === [] ? 'cleared' : 'updated'));

        return true;
    }
}
