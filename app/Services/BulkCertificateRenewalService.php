<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Log;

/**
 * Renews certificates for selected sites. Panel sites and sites without SSL
 * rights are skipped. One failing site does not stop the other sites.
 */
class BulkCertificateRenewalService
{
    public function __construct(
        private CertificateRenewalService $renewal,
        private Gate $gate,
    ) {}

    /**
     * @param  array<int, mixed>  $siteIds
     * @return array{results: array<int, array<string, string>>, renewed: int, skipped: int, failed: int}
     */
    public function renew(array $siteIds, ?Authenticatable $user = null): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('strval', $siteIds),
            static fn (string $id): bool => $id !== ''
        )));

        $results = [];
        $renewed = 0;
        $skipped = 0;
        $failed = 0;

        $sites = Site::whereIn('site_id', $ids)->get()->keyBy(
            static fn (Site $site): string => (string) $site->site_id
        );

        foreach ($ids as $id) {
            $site = $sites->get($id);

            if (! $site instanceof Site) {
                continue;
            }
            if ($site->isPanel() || ! $this->allowed($user, $site)) {
                $skipped++;
                $results[] = $this->result($site, 'skipped', 'Certificate cannot be renewed');

                continue;
            }

            try {
                $success = $this->renewal->renewCertificate($site);
            } catch (\Throwable $e) {
                Log::warning('Bulk SSL renewal failed', [
                    'site_id' => (string) $site->site_id,
                ]);
                $success = false;
            }

            if ($success) {
                $renewed++;
            } else {
                $failed++;
            }

            $results[] = $this->result($site, $success ? 'renewed' : 'failed', '');
        }

        return [
            'results' => $results,
            'renewed' => $renewed,
            'skipped' => $skipped,
            'failed' => $failed,
        ];
    }

    /** @return array<string, string> */
    private function result(Site $site, string $status, string $reason): array
    {
        return [
            'site_id' => (string) $site->site_id,
            'domain' => (string) $site->domain,
            'status' => $status,
            'reason' => $reason,
        ];
    }

    private function allowed(?Authenticatable $user, Site $site): bool
    {
        if ($user instanceof Authenticatable) {
            return $this->gate->forUser($user)->allows('manageSsl', $site);
        }

        return $this->gate->allows('manageSsl', $site);
    }
}
