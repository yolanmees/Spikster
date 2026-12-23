<?php

namespace App\Services;

use App\Jobs\Email\CreateAliasSSH;
use App\Jobs\Email\CreateEmailAccountSSH;
use App\Jobs\Email\CreateForwarderSSH;
use App\Jobs\Email\DeleteAliasSSH;
use App\Jobs\Email\DeleteEmailAccountSSH;
use App\Jobs\Email\DeleteForwarderSSH;
use App\Jobs\Email\InstallRoundcubeSSH;
use App\Jobs\Email\ProvisionDavSSH;
use App\Jobs\Email\SetupDavSSH;
use App\Jobs\Email\SetupDKIMSSH;
use App\Jobs\Email\UpdateAutoResponderSSH;
use App\Jobs\Email\UpdateEmailFiltersSSH;
use App\Jobs\Email\UpdateEmailPasswordSSH;
use App\Jobs\Email\UpdateEmailQuotaSSH;
use App\Models\EmailAccount;
use App\Models\EmailAlias;
use App\Models\EmailAutoresponder;
use App\Models\EmailDkimKey;
use App\Models\EmailForwarder;
use App\Models\Site;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class EmailService
{
    public function __construct(protected EmailAccountShareService $shares) {}

    /**
     * Create a new email account.
     *
     * @throws ValidationException
     */
    /** @param array<string, mixed> $data */
    public function createEmailAccount(Site $site, array $data): EmailAccount
    {
        $server = $site->server;
        if (! $server) {
            throw new \RuntimeException('Site has no server.');
        }

        // Validate input
        $validator = Validator::make($data, [
            'email' => 'required|email|unique:email_accounts,email',
            'password' => 'required|string|min:8',
            'quota_mb' => 'nullable|integer|min:0',
            'spam_filter' => 'nullable|boolean',
            'spam_score' => 'nullable|numeric|min:0|max:10',
            'antivirus' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        // Validate email domain belongs to site
        if (! $this->validateEmailDomain($data['email'], $site)) {
            throw ValidationException::withMessages([
                'email' => ['Email domain does not belong to this site.'],
            ]);
        }

        // Create email account
        $account = EmailAccount::create([
            'site_id' => $site->id,
            'email' => $data['email'],
            'password' => $data['password'], // Will be auto-hashed by model
            'quota_mb' => $data['quota_mb'] ?? 1024,
            'spam_filter' => $data['spam_filter'] ?? true,
            'spam_score' => $data['spam_score'] ?? 5.0,
            'antivirus' => $data['antivirus'] ?? true,
            'active' => true,
        ]);

        // Dispatch SSH job to create mailbox
        CreateEmailAccountSSH::dispatch($server, $account);

        // Give the new mailbox a calendar and an address book
        ProvisionDavSSH::dispatch($server, $site->domain, [$account->username]);

        return $account;
    }

    /**
     * Update email account settings.
     *
     * @throws ValidationException
     */
    /** @param array<string, mixed> $data */
    public function updateEmailAccount(EmailAccount $account, array $data): EmailAccount
    {
        $validator = Validator::make($data, [
            'password' => 'nullable|string|min:8',
            'quota_mb' => 'nullable|integer|min:0',
            'spam_filter' => 'nullable|boolean',
            'spam_score' => 'nullable|numeric|min:0|max:10',
            'antivirus' => 'nullable|boolean',
            'active' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $site = $account->site;

        // Update password if provided
        if (isset($data['password'])) {
            $account->password = $data['password'];
            if ($site && $site->server) {
                UpdateEmailPasswordSSH::dispatch($site->server, $account);
            }
        }

        // Update quota if changed
        if (isset($data['quota_mb']) && $data['quota_mb'] !== $account->quota_mb) {
            $account->quota_mb = $data['quota_mb'];
            if ($site && $site->server) {
                UpdateEmailQuotaSSH::dispatch($site->server, $account);
            }
        }

        // Propagate antispam/antivirus changes to the server
        $filterFields = ['spam_filter', 'spam_score', 'antivirus'];
        $filterChanged = collect($filterFields)->contains(
            fn ($field) => isset($data[$field]) && $data[$field] != $account->$field
        );

        // Update other settings
        $account->fill($data);
        $account->save();

        if ($filterChanged && $site && $site->server) {
            UpdateEmailFiltersSSH::dispatch($site->server, $account);
        }

        return $account;
    }

    /**
     * Find an email account by its id.
     */
    public function getEmailAccount(int|string $accountId): ?EmailAccount
    {
        return EmailAccount::find($accountId);
    }

    /**
     * Delete email account.
     */
    public function deleteEmailAccount(EmailAccount $account): bool
    {
        $site = $account->site;

        // Dispatch SSH job to remove mailbox
        if ($site && $site->server) {
            DeleteEmailAccountSSH::dispatch($site->server, $account);
        }

        // Delete related records (cascade will handle this)
        return (bool) $account->delete();
    }

    /**
     * Create email forwarder.
     *
     * @throws ValidationException
     */
    /** @param array<string, mixed> $data */
    public function createForwarder(Site $site, array $data): EmailForwarder
    {
        $server = $site->server;
        if (! $server) {
            throw new \RuntimeException('Site has no server.');
        }

        $validator = Validator::make($data, [
            'source' => 'required|string',
            'destination' => 'required|string',
            'keep_copy' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        // A source starting with @ is a catch all for that domain.
        if (! str_starts_with($data['source'], '@')) {
            // Not a catch-all, validate full email
            if (! $this->validateEmailDomain($data['source'], $site)) {
                throw ValidationException::withMessages([
                    'source' => ['Source email domain does not belong to this site.'],
                ]);
            }
        }

        // Create forwarder
        $forwarder = EmailForwarder::create([
            'site_id' => $site->id,
            'source' => $data['source'],
            'destination' => $data['destination'],
            'keep_copy' => $data['keep_copy'] ?? false,
            'active' => true,
        ]);

        // Dispatch SSH job
        CreateForwarderSSH::dispatch($server, $forwarder);

        return $forwarder;
    }

    /**
     * Delete email forwarder.
     */
    public function deleteForwarder(EmailForwarder $forwarder): bool
    {
        $site = $forwarder->site;

        if ($site && $site->server) {
            DeleteForwarderSSH::dispatch($site->server, $forwarder);
        }

        return (bool) $forwarder->delete();
    }

    /**
     * Create email alias.
     *
     * @throws ValidationException
     */
    public function createAlias(EmailAccount $account, string $alias): EmailAlias
    {
        $validator = Validator::make(['alias' => $alias], [
            'alias' => 'required|email|unique:email_aliases,alias',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $site = $account->site;

        // Validate alias domain belongs to site
        if (! $site || ! $this->validateEmailDomain($alias, $site)) {
            throw ValidationException::withMessages([
                'alias' => ['Alias domain does not belong to this site.'],
            ]);
        }

        // Create alias
        $emailAlias = EmailAlias::create([
            'email_account_id' => $account->id,
            'alias' => $alias,
        ]);

        // Dispatch SSH job
        if ($site->server) {
            CreateAliasSSH::dispatch($site->server, $emailAlias);
        }

        return $emailAlias;
    }

    /**
     * Delete email alias.
     */
    public function deleteAlias(EmailAlias $alias): bool
    {
        $account = $alias->emailAccount;
        $site = $account?->site;

        if ($site && $site->server) {
            DeleteAliasSSH::dispatch($site->server, $alias);
        }

        return (bool) $alias->delete();
    }

    /**
     * Setup DKIM for domain.
     */
    public function setupDKIM(Site $site, ?string $selector = 'default'): EmailDkimKey
    {
        // Check if DKIM already exists
        $existingKey = EmailDkimKey::where('site_id', $site->id)
            ->where('domain', $site->domain)
            ->where('selector', $selector)
            ->first();

        if ($existingKey) {
            return $existingKey;
        }

        // Create placeholder (SSH job will generate actual keys)
        $dkimKey = EmailDkimKey::create([
            'site_id' => $site->id,
            'domain' => $site->domain,
            'selector' => $selector,
            'private_key' => '', // Will be filled by SSH job
            'public_key' => '', // Will be filled by SSH job
            'active' => false,
        ]);

        // Dispatch SSH job to generate keys
        if ($site->server) {
            SetupDKIMSSH::dispatch($site->server, $dkimKey);
        }

        return $dkimKey;
    }

    /**
     * Generate SPF record for domain.
     */
    /** @param array<string, mixed> $config */
    public function generateSPFRecord(Site $site, array $config = []): string
    {
        $ipAddresses = $config['ip_addresses'] ?? array_filter([$site->server()->first()?->ip]);
        $includeDomains = $config['include_domains'] ?? [];
        $policy = $config['policy'] ?? '~all';

        $spf = 'v=spf1';

        // Add IP addresses
        foreach ($ipAddresses as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                $spf .= " ip4:{$ip}";
            } elseif (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                $spf .= " ip6:{$ip}";
            }
        }

        // Add include domains
        foreach ($includeDomains as $domain) {
            $spf .= " include:{$domain}";
        }

        // Add policy
        $spf .= " {$policy}";

        return $spf;
    }

    /**
     * Generate DMARC record for domain.
     */
    /** @param array<string, mixed> $config */
    public function generateDMARCRecord(Site $site, array $config = []): string
    {
        $policy = $config['policy'] ?? 'quarantine';
        $subdomainPolicy = $config['subdomain_policy'] ?? 'quarantine';
        $reportEmail = $config['report_email'] ?? null;
        $percentage = $config['percentage'] ?? 100;

        $dmarc = "v=DMARC1; p={$policy}; sp={$subdomainPolicy}; pct={$percentage}";

        if ($reportEmail) {
            $dmarc .= "; rua=mailto:{$reportEmail}";
        }

        return $dmarc;
    }

    /**
     * Set or update autoresponder.
     *
     * @throws ValidationException
     */
    /** @param array<string, mixed> $data */
    public function setAutoresponder(EmailAccount $account, array $data): EmailAutoresponder
    {
        $validator = Validator::make($data, [
            'subject' => 'nullable|string|max:255',
            'message' => 'nullable|string',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'enabled' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        // Update or create autoresponder
        $autoresponder = $account->autoresponder()->updateOrCreate(
            ['email_account_id' => $account->id],
            $data
        );

        // Dispatch SSH job to update Sieve script
        $site = $account->site;
        if ($site && $site->server) {
            UpdateAutoResponderSSH::dispatch($site->server, $autoresponder);
        }

        return $autoresponder;
    }

    /**
     * Get quota usage for email account.
     */
    /** @return array<string, mixed> */
    public function getQuotaUsage(EmailAccount $account): array
    {
        $usage = $account->quotaUsage;
        $usedMb = $usage->used_mb ?? 0;
        $availableMb = max($account->quota_mb - $usedMb, 0);

        return [
            'quota_mb' => $account->quota_mb,
            'used_mb' => $usedMb,
            'percentage' => $account->getQuotaPercentage(),
            'messages_count' => $usage->messages_count ?? 0,
            'quota_warning' => $usage?->isWarning() ?? false,
            'quota_critical' => $usage?->isCritical() ?? false,
            'is_exceeded' => $account->isQuotaExceeded(),
            'available_mb' => $availableMb,
            'used_formatted' => $this->formatQuotaMb($usedMb),
            'quota_formatted' => $this->formatQuotaMb($account->quota_mb),
            'available_formatted' => $this->formatQuotaMb($availableMb),
            'is_warning' => $usage?->isWarning() ?? false,
            'is_critical' => $usage?->isCritical() ?? false,
        ];
    }

    /**
     * Format a quota in megabytes for display.
     */
    private function formatQuotaMb(int $mb): string
    {
        if ($mb >= 1024) {
            return number_format($mb / 1024, 2).' GB';
        }

        return number_format($mb).' MB';
    }

    /**
     * Validate email domain belongs to site.
     */
    protected function validateEmailDomain(string $email, Site $site): bool
    {
        $emailDomain = explode('@', $email)[1] ?? '';

        // Check main domain
        if ($emailDomain === $site->domain) {
            return true;
        }

        // Check aliases
        $aliases = $site->aliases()->pluck('domain')->toArray();

        return in_array($emailDomain, $aliases);
    }

    /**
     * Get all email accounts for a site.
     *
     * @return Collection<int, EmailAccount>
     */
    /** @return Collection<int, EmailAccount> */
    public function getAccountsBySite(Site $site): Collection
    {
        return EmailAccount::where('site_id', $site->id)
            ->with(['aliases', 'autoresponder', 'quotaUsage'])
            ->orderBy('email')
            ->get();
    }

    /**
     * Get all forwarders for a site.
     */
    /** @return Collection<int, EmailForwarder> */
    public function getForwardersBySite(Site $site): Collection
    {
        return EmailForwarder::where('site_id', $site->id)
            ->orderBy('source')
            ->get();
    }

    /**
     * Search email accounts.
     */
    /** @return Collection<int, EmailAccount> */
    public function searchAccounts(Site $site, string $query): Collection
    {
        return EmailAccount::where('site_id', $site->id)
            ->where('email', 'like', "%{$query}%")
            ->with(['aliases', 'quotaUsage'])
            ->get();
    }

    /**
     * Get email statistics for site.
     */
    /** @return array<string, mixed> */
    public function getSiteStatistics(Site $site): array
    {
        $accounts = EmailAccount::where('site_id', $site->id);
        $forwarders = EmailForwarder::where('site_id', $site->id);

        return [
            'total_accounts' => $accounts->count(),
            'active_accounts' => $accounts->where('active', true)->count(),
            'total_forwarders' => $forwarders->count(),
            'total_quota_mb' => $accounts->sum('quota_mb'),
            'total_used_mb' => $accounts->with('quotaUsage')->get()
                ->sum(fn ($a) => $a->quotaUsage->used_mb ?? 0),
            'accounts_over_quota' => $accounts->get()
                ->filter(fn ($a) => $a->isQuotaExceeded())
                ->count(),
        ];
    }

    /**
     * Install Roundcube webmail for site.
     */
    public function installRoundcube(Site $site): void
    {
        InstallRoundcubeSSH::dispatch($site);
    }

    /**
     * Enable CalDAV and CardDAV on the site server.
     */
    public function setupDav(Site $site): void
    {
        $server = $site->server;

        if ($server) {
            SetupDavSSH::dispatch($server, $site->domain);
        }
    }

    /**
     * Client discovery URLs for CalDAV and CardDAV on a site.
     *
     * @return array<string, string>
     */
    public function davDiscovery(Site $site): array
    {
        return self::davDiscoveryUrls($site->domain);
    }

    /**
     * @return array<string, string>
     */
    public static function davDiscoveryUrls(string $domain): array
    {
        return [
            'caldav_url' => "https://{$domain}/.well-known/caldav",
            'carddav_url' => "https://{$domain}/.well-known/carddav",
            'caldav_endpoint' => "https://{$domain}/caldav/",
            'carddav_endpoint' => "https://{$domain}/carddav/",
        ];
    }

    /**
     * Create default calendars and address books for all site mailboxes.
     */
    public function provisionDav(Site $site): void
    {
        $server = $site->server;

        if (! $server) {
            return;
        }

        $usernames = EmailAccount::where('site_id', $site->id)
            ->pluck('email')
            ->map(fn (string $email) => explode('@', $email)[0])
            ->values()
            ->all();

        if ($usernames !== []) {
            ProvisionDavSSH::dispatch($server, $site->domain, array_values($usernames));
        }
    }

    /**
     * Generate Roundcube auto-login token.
     */
    public function generateWebmailToken(EmailAccount $account, string $password, ?string $login = null): string
    {
        $data = [
            'email' => $login ?? $account->email,
            'password' => $password,
            'timestamp' => now()->timestamp,
        ];

        $token = base64_encode((string) json_encode($data));

        // Encrypt token for security
        return encrypt($token);
    }

    /**
     * Get webmail URL with auto-login token.
     */
    public function getWebmailUrl(EmailAccount $account, string $password): string
    {
        $token = $this->generateWebmailToken($account, $password);
        $site = $account->site;
        $domain = $site ? $site->domain : '';

        return "https://{$domain}/webmail?autologin={$token}";
    }

    /**
     * Generate a webmail URL for a mailbox shared with the current user.
     *
     * The login name follows Dovecot master user syntax, so a delegate uses
     * their panel password in Roundcube and in normal IMAP clients.
     */
    public function getSharedWebmailUrl(EmailAccount $account, User $user): string
    {
        $token = $this->generateWebmailToken(
            $account,
            $user->getAuthPassword() ?: $account->email,
            $this->shares->webmailLogin($account, $user)
        );
        $site = $account->site;
        $domain = $site ? $site->domain : '';

        return "https://{$domain}/webmail?autologin={$token}";
    }
}
