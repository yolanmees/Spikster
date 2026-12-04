<?php

namespace App\Services;

use App\Models\Site;

class CertificateVerificationService
{
    public function __construct(protected SslCertificateService $certificates) {}

    /**
     * Check whether the site certificate covers the site domain and has a trusted chain.
     *
     * @return array{checked: bool, hostname_match: bool, chain_valid: bool, valid_to: string|null, errors: list<string>}
     */
    public function verify(Site $site): array
    {
        $info = $this->certificates->getCertificateInfo($site);

        if (! $info['available']) {
            return [
                'checked' => false,
                'hostname_match' => false,
                'chain_valid' => false,
                'valid_to' => null,
                'errors' => ['No certificate found for this site.'],
            ];
        }

        $hostnameMatch = $this->matchesHostname($site->domain, $this->certificateNames($info));
        $chainValid = $this->certificates->isChainValid($site);

        $errors = [];

        if (! $hostnameMatch) {
            $errors[] = 'Certificate does not cover '.$site->domain.'.';
        }

        if (! $chainValid) {
            $errors[] = 'Certificate chain is not trusted.';
        }

        if ($info['is_expired']) {
            $errors[] = 'Certificate has expired.';
        }

        return [
            'checked' => true,
            'hostname_match' => $hostnameMatch,
            'chain_valid' => $chainValid,
            'valid_to' => $info['valid_to'] ?? null,
            'errors' => $errors,
        ];
    }

    /**
     * Collect subject alternative names and the common name.
     *
     * @param  array{subject?: string|null, subject_alt_names?: array<int, string>}  $info
     * @return list<string>
     */
    protected function certificateNames(array $info): array
    {
        $names = [];

        foreach ($info['subject_alt_names'] ?? [] as $name) {
            if (trim($name) !== '') {
                $names[] = strtolower(trim($name));
            }
        }

        $subject = $info['subject'] ?? null;

        if (is_string($subject) && trim($subject) !== '') {
            $names[] = strtolower(trim($subject));
        }

        return $names;
    }

    /**
     * Match a host against exact names and single label wildcards.
     *
     * @param  list<string>  $names
     */
    public function matchesHostname(string $hostname, array $names): bool
    {
        $host = strtolower(rtrim(trim($hostname), '.'));

        foreach ($names as $name) {
            $name = strtolower(rtrim(trim($name), '.'));

            if ($name === '' || $name === '*') {
                continue;
            }

            if ($name === $host) {
                return true;
            }

            if (str_starts_with($name, '*.')) {
                $suffix = substr($name, 2);
                $prefixLength = strlen($host) - strlen($suffix) - 1;

                if ($prefixLength > 0
                    && str_ends_with($host, '.'.$suffix)
                    && ! str_contains(substr($host, 0, $prefixLength), '.')) {
                    return true;
                }
            }
        }

        return false;
    }
}
