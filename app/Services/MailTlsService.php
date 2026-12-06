<?php

namespace App\Services;

use App\Jobs\Email\SetupMailTlsSSH;
use App\Models\Site;

class MailTlsService
{
    public function __construct(protected SslCertificateService $certificates) {}

    /**
     * Certificate status for the webmail, mail and DAV host names.
     *
     * @return array<string, mixed>
     */
    public function status(Site $site): array
    {
        $info = $this->certificates->getCertificateInfo($site);
        $domain = $site->domain;

        return [
            'domain' => $domain,
            'certificate_available' => (bool) ($info['available'] ?? false),
            'days_remaining' => (int) ($info['days_remaining'] ?? 0),
            'is_expired' => (bool) ($info['is_expired'] ?? false),
            'webmail_url' => "https://{$domain}/webmail",
            'dav' => EmailService::davDiscoveryUrls($domain),
        ];
    }

    /**
     * Queue the site certificate for Dovecot and Postfix.
     */
    public function apply(Site $site): void
    {
        if ($site->server) {
            SetupMailTlsSSH::dispatch($site->server, $site->domain);
        }
    }
}
