<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Controls the maintenance page for a site.
 *
 * The daemon edits the nginx vhost. The database column only records the
 * requested state so the UI can show it. On failure the old state is kept.
 */
class MaintenanceModeService
{
    public function __construct(protected DaemonService $daemon) {}

    public function set(Site $site, bool $enabled): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change maintenance mode for the panel site');
        }

        $previous = (bool) $site->maintenance_mode;

        if (! $this->apply($site, $enabled, $this->bypassIps($site))) {
            return false;
        }

        $site->update(['maintenance_mode' => $enabled]);
        AuditService::logUpdate($site, [
            'maintenance_mode' => $previous,
        ], 'Maintenance mode '.($enabled ? 'enabled' : 'disabled'));

        return true;
    }

    /**
     * Replace the list of client IPs that may open the site during maintenance.
     *
     * @param  array<mixed>  $ips
     */
    public function setBypassIps(Site $site, array $ips): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change maintenance bypass for the panel site');
        }

        $normalized = self::normalizeIps($ips);
        $previous = $this->bypassIps($site);

        if (! $this->apply($site, (bool) $site->maintenance_mode, $normalized)) {
            return false;
        }

        $site->update(['maintenance_bypass_ips' => $normalized]);
        AuditService::logUpdate($site, [
            'maintenance_bypass_ips' => $previous,
        ], 'Maintenance bypass IPs updated');

        return true;
    }

    /**
     * @return list<string>
     */
    public function bypassIps(Site $site): array
    {
        $stored = $site->maintenance_bypass_ips;

        return is_array($stored) ? self::normalizeIps($stored) : [];
    }

    /**
     * Validate, canonicalize and deduplicate IP addresses.
     *
     * @param  array<mixed>  $ips
     * @return list<string>
     */
    public static function normalizeIps(array $ips): array
    {
        $result = [];

        foreach ($ips as $value) {
            if (! is_string($value)) {
                throw new \InvalidArgumentException('Invalid bypass IP address');
            }

            $ip = trim($value);
            if ($ip === '') {
                continue;
            }

            if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                throw new \InvalidArgumentException("Invalid bypass IP address: {$ip}");
            }

            $packed = inet_pton($ip);
            $canonical = $packed === false ? $ip : (inet_ntop($packed) ?: $ip);

            if (! in_array($canonical, $result, true)) {
                $result[] = $canonical;
            }
        }

        return $result;
    }

    /**
     * @param  list<string>  $bypassIps
     */
    private function apply(Site $site, bool $enabled, array $bypassIps): bool
    {
        try {
            $ok = $this->daemon->setMaintenanceMode($site->username, $enabled, $bypassIps);
        } catch (\Throwable $e) {
            Log::error('MaintenanceModeService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('MaintenanceModeService: daemon rejected maintenance change', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        return true;
    }
}
