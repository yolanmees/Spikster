<?php

namespace App\Http\Controllers;

use App\Models\EmailAccount;
use App\Models\EmailAlias;
use App\Models\EmailForwarder;
use App\Models\EmailMailingList;
use App\Models\Site;
use App\Models\User;
use App\Services\EmailAccountShareService;
use App\Services\EmailMailingListService;
use App\Services\EmailService;
use App\Services\MailTlsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class EmailController extends Controller
{
    public function __construct(
        protected EmailService $emailService,
        protected EmailAccountShareService $shares
    ) {}

    /**
     * Get all email accounts for a site.
     *
     * @OA\Get(
     *     path="/api/sites/{site_id}/email/accounts",
     *     tags={"Email"},
     *     summary="List email accounts",
     *
     *     @OA\Parameter(name="site_id", in="path", required=true),
     *
     *     @OA\Response(response=200, description="List of email accounts")
     * )
     */
    public function indexAccounts(string $site_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageEmail', $site);
        $accounts = $this->emailService->getAccountsBySite($site);

        return response()->json([
            'accounts' => $accounts->map(function ($account) {
                return [
                    'id' => $account->id,
                    'email' => $account->email,
                    'quota_mb' => $account->quota_mb,
                    'quota_usage' => $this->emailService->getQuotaUsage($account),
                    'spam_filter' => $account->spam_filter,
                    'antivirus' => $account->antivirus,
                    'active' => $account->active,
                    'aliases_count' => $account->aliases->count(),
                    'has_autoresponder' => $account->autoresponder->enabled ?? false,
                    'created_at' => $account->created_at,
                ];
            }),
        ]);
    }

    /**
     * Create email account.
     *
     * @OA\Post(
     *     path="/api/sites/{site_id}/email/accounts",
     *     tags={"Email"},
     *     summary="Create email account",
     *
     *     @OA\RequestBody(required=true),
     *
     *     @OA\Response(response=201, description="Email account created")
     * )
     */
    public function createAccount(Request $request, string $site_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageEmail', $site);

        try {
            $account = $this->emailService->createEmailAccount($site, $request->all());

            return response()->json([
                'message' => 'Email account created successfully',
                'account' => [
                    'id' => $account->id,
                    'email' => $account->email,
                    'quota_mb' => $account->quota_mb,
                    'webmail_url' => "https://mail.{$site->domain}",
                    'imap' => [
                        'server' => "mail.{$site->domain}",
                        'port' => 993,
                        'ssl' => true,
                    ],
                    'smtp' => [
                        'server' => "mail.{$site->domain}",
                        'port' => 587,
                        'ssl' => 'starttls',
                    ],
                ],
            ], 201);

        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        }
    }

    /**
     * Update email account.
     *
     * @OA\Patch(
     *     path="/api/sites/{site_id}/email/accounts/{account_id}",
     *     tags={"Email"},
     *     summary="Update email account",
     *
     *     @OA\Response(response=200, description="Account updated")
     * )
     */
    public function updateAccount(Request $request, string $site_id, int $account_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageEmail', $site);
        $account = EmailAccount::where('id', $account_id)
            ->whereHas('site', fn ($q) => $q->where('site_id', $site_id))
            ->firstOrFail();

        try {
            $updated = $this->emailService->updateEmailAccount($account, $request->all());

            return response()->json([
                'message' => 'Email account updated successfully',
                'account' => $updated,
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        }
    }

    /**
     * Delete email account.
     *
     * @OA\Delete(
     *     path="/api/sites/{site_id}/email/accounts/{account_id}",
     *     tags={"Email"},
     *     summary="Delete email account",
     *
     *     @OA\Response(response=200, description="Account deleted")
     * )
     */
    public function deleteAccount(string $site_id, int $account_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageEmail', $site);
        $account = EmailAccount::where('id', $account_id)
            ->whereHas('site', fn ($q) => $q->where('site_id', $site_id))
            ->firstOrFail();

        $this->emailService->deleteEmailAccount($account);

        return response()->json([
            'message' => 'Email account deleted successfully',
        ]);
    }

    /**
     * Get quota usage for email account.
     *
     * @OA\Get(
     *     path="/api/sites/{site_id}/email/accounts/{account_id}/quota",
     *     tags={"Email"},
     *     summary="Get quota usage",
     *
     *     @OA\Response(response=200, description="Quota information")
     * )
     */
    public function getQuota(string $site_id, int $account_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageEmail', $site);
        $account = EmailAccount::where('id', $account_id)
            ->whereHas('site', fn ($q) => $q->where('site_id', $site_id))
            ->firstOrFail();

        return response()->json($this->emailService->getQuotaUsage($account));
    }

    /**
     * List email forwarders.
     *
     * @OA\Get(
     *     path="/api/sites/{site_id}/email/forwarders",
     *     tags={"Email"},
     *     summary="List email forwarders",
     *
     *     @OA\Response(response=200, description="List of forwarders")
     * )
     */
    public function indexForwarders(string $site_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageEmail', $site);
        $forwarders = $this->emailService->getForwardersBySite($site);

        return response()->json(['forwarders' => $forwarders]);
    }

    /**
     * Create email forwarder.
     *
     * @OA\Post(
     *     path="/api/sites/{site_id}/email/forwarders",
     *     tags={"Email"},
     *     summary="Create email forwarder",
     *
     *     @OA\Response(response=201, description="Forwarder created")
     * )
     */
    public function createForwarder(Request $request, string $site_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageEmail', $site);

        try {
            $forwarder = $this->emailService->createForwarder($site, $request->all());

            return response()->json([
                'message' => 'Email forwarder created successfully',
                'forwarder' => $forwarder,
            ], 201);

        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        }
    }

    /**
     * Delete email forwarder.
     *
     * @OA\Delete(
     *     path="/api/sites/{site_id}/email/forwarders/{forwarder_id}",
     *     tags={"Email"},
     *     summary="Delete email forwarder",
     *
     *     @OA\Response(response=200, description="Forwarder deleted")
     * )
     */
    public function deleteForwarder(string $site_id, int $forwarder_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageEmail', $site);
        $forwarder = EmailForwarder::where('id', $forwarder_id)
            ->whereHas('site', fn ($q) => $q->where('site_id', $site_id))
            ->firstOrFail();

        $this->emailService->deleteForwarder($forwarder);

        return response()->json([
            'message' => 'Email forwarder deleted successfully',
        ]);
    }

    /**
     * List email aliases for account.
     *
     * @OA\Get(
     *     path="/api/sites/{site_id}/email/accounts/{account_id}/aliases",
     *     tags={"Email"},
     *     summary="List email aliases",
     *
     *     @OA\Response(response=200, description="List of aliases")
     * )
     */
    public function indexAliases(string $site_id, int $account_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageEmail', $site);
        $account = EmailAccount::where('id', $account_id)
            ->whereHas('site', fn ($q) => $q->where('site_id', $site_id))
            ->with('aliases')
            ->firstOrFail();

        return response()->json(['aliases' => $account->aliases]);
    }

    /**
     * Create email alias.
     *
     * @OA\Post(
     *     path="/api/sites/{site_id}/email/accounts/{account_id}/aliases",
     *     tags={"Email"},
     *     summary="Create email alias",
     *
     *     @OA\Response(response=201, description="Alias created")
     * )
     */
    public function createAlias(Request $request, string $site_id, int $account_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageEmail', $site);
        $account = EmailAccount::where('id', $account_id)
            ->whereHas('site', fn ($q) => $q->where('site_id', $site_id))
            ->firstOrFail();

        try {
            $alias = $this->emailService->createAlias($account, $request->input('alias'));

            return response()->json([
                'message' => 'Email alias created successfully',
                'alias' => $alias,
            ], 201);

        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        }
    }

    /**
     * Delete email alias.
     *
     * @OA\Delete(
     *     path="/api/sites/{site_id}/email/aliases/{alias_id}",
     *     tags={"Email"},
     *     summary="Delete email alias",
     *
     *     @OA\Response(response=200, description="Alias deleted")
     * )
     */
    public function deleteAlias(string $site_id, int $alias_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageEmail', $site);
        $alias = EmailAlias::where('id', $alias_id)
            ->whereHas('emailAccount.site', fn ($q) => $q->where('site_id', $site_id))
            ->firstOrFail();

        $this->emailService->deleteAlias($alias);

        return response()->json([
            'message' => 'Email alias deleted successfully',
        ]);
    }

    /**
     * Setup DKIM for domain.
     *
     * @OA\Post(
     *     path="/api/sites/{site_id}/email/dkim",
     *     tags={"Email"},
     *     summary="Setup DKIM",
     *
     *     @OA\Response(response=200, description="DKIM setup initiated")
     * )
     */
    public function setupDKIM(Request $request, string $site_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageEmail', $site);
        $selector = $request->input('selector', 'default');

        $dkimKey = $this->emailService->setupDKIM($site, $selector);

        return response()->json([
            'message' => 'DKIM setup initiated. Check back in a few minutes.',
            'dns_record' => [
                'type' => 'TXT',
                'name' => $dkimKey->dns_record_name,
                'value' => $dkimKey->dns_record_value,
            ],
        ]);
    }

    /**
     * Generate SPF record.
     *
     * @OA\Post(
     *     path="/api/sites/{site_id}/email/spf",
     *     tags={"Email"},
     *     summary="Generate SPF record",
     *
     *     @OA\Response(response=200, description="SPF record generated")
     * )
     */
    public function generateSPF(Request $request, string $site_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageEmail', $site);
        $spf = $this->emailService->generateSPFRecord($site, $request->all());

        return response()->json([
            'dns_record' => [
                'type' => 'TXT',
                'name' => '@',
                'value' => $spf,
            ],
        ]);
    }

    /**
     * Generate DMARC record.
     *
     * @OA\Post(
     *     path="/api/sites/{site_id}/email/dmarc",
     *     tags={"Email"},
     *     summary="Generate DMARC record",
     *
     *     @OA\Response(response=200, description="DMARC record generated")
     * )
     */
    public function generateDMARC(Request $request, string $site_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageEmail', $site);
        $dmarc = $this->emailService->generateDMARCRecord($site, $request->all());

        return response()->json([
            'dns_record' => [
                'type' => 'TXT',
                'name' => '_dmarc',
                'value' => $dmarc,
            ],
        ]);
    }

    /**
     * Set autoresponder.
     *
     * @OA\Post(
     *     path="/api/sites/{site_id}/email/accounts/{account_id}/autoresponder",
     *     tags={"Email"},
     *     summary="Set autoresponder",
     *
     *     @OA\Response(response=200, description="Autoresponder configured")
     * )
     */
    public function setAutoresponder(Request $request, string $site_id, int $account_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageEmail', $site);
        $account = EmailAccount::where('id', $account_id)
            ->whereHas('site', fn ($q) => $q->where('site_id', $site_id))
            ->firstOrFail();

        try {
            $autoresponder = $this->emailService->setAutoresponder($account, $request->all());

            return response()->json([
                'message' => 'Autoresponder configured successfully',
                'autoresponder' => $autoresponder,
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        }
    }

    /**
     * Get email statistics for site.
     *
     * @OA\Get(
     *     path="/api/sites/{site_id}/email/statistics",
     *     tags={"Email"},
     *     summary="Get email statistics",
     *
     *     @OA\Response(response=200, description="Email statistics")
     * )
     */
    public function getStatistics(string $site_id): JsonResponse
    {
        $this->authorize('email.view');
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $stats = $this->emailService->getSiteStatistics($site);

        return response()->json($stats);
    }

    /**
     * Get CalDAV and CardDAV client discovery URLs.
     *
     * @OA\Get(
     *     path="/api/sites/{site_id}/email/dav",
     *     summary="Get calendar and contacts discovery URLs",
     *     tags={"Email"},
     *
     *     @OA\Parameter(name="site_id", in="path", required=true, @OA\Schema(type="string")),
     *
     *     @OA\Response(response=200, description="Discovery URLs returned"),
     *     @OA\Response(response=404, description="Site not found")
     * )
     */
    public function davDiscovery(string $site_id): JsonResponse
    {
        $this->authorize('email.configure');
        $site = Site::where('site_id', $site_id)->firstOrFail();

        return response()->json([
            'discovery' => $this->emailService->davDiscovery($site),
        ]);
    }

    /**
     * Queue the CalDAV and CardDAV setup for a site.
     *
     * @OA\Post(
     *     path="/api/sites/{site_id}/email/dav/setup",
     *     summary="Enable calendar and contacts access",
     *     tags={"Email"},
     *
     *     @OA\Parameter(name="site_id", in="path", required=true, @OA\Schema(type="string")),
     *
     *     @OA\Response(response=202, description="Setup queued"),
     *     @OA\Response(response=404, description="Site not found")
     * )
     */
    public function setupDav(string $site_id): JsonResponse
    {
        $this->authorize('email.configure');
        $site = Site::where('site_id', $site_id)->firstOrFail();

        $this->emailService->setupDav($site);

        return response()->json([
            'message' => 'Calendar and contacts setup queued',
            'discovery' => $this->emailService->davDiscovery($site),
        ], 202);
    }

    /**
     * Queue default calendar and address book folders for site mailboxes.
     *
     * @OA\Post(
     *     path="/api/sites/{site_id}/email/dav/provision",
     *     summary="Create default calendar and contacts folders",
     *     tags={"Email"},
     *
     *     @OA\Parameter(name="site_id", in="path", required=true, @OA\Schema(type="string")),
     *
     *     @OA\Response(response=202, description="Provisioning queued"),
     *     @OA\Response(response=404, description="Site not found")
     * )
     */
    public function provisionDav(string $site_id): JsonResponse
    {
        $this->authorize('email.configure');
        $site = Site::where('site_id', $site_id)->firstOrFail();

        $this->emailService->provisionDav($site);

        return response()->json([
            'message' => 'Calendar and contacts folders queued',
        ], 202);
    }

    /**
     * Get certificate status for webmail, mail and DAV.
     *
     * @OA\Get(
     *     path="/api/sites/{site_id}/email/tls",
     *     summary="Get mail certificate status",
     *     tags={"Email"},
     *
     *     @OA\Parameter(name="site_id", in="path", required=true, @OA\Schema(type="string")),
     *
     *     @OA\Response(response=200, description="Certificate status returned"),
     *     @OA\Response(response=404, description="Site not found")
     * )
     */
    public function tlsStatus(string $site_id, MailTlsService $tls): JsonResponse
    {
        $this->authorize('email.configure');
        $site = Site::where('site_id', $site_id)->firstOrFail();

        return response()->json(['tls' => $tls->status($site)]);
    }

    /**
     * Queue the site certificate for Dovecot and Postfix.
     *
     * @OA\Post(
     *     path="/api/sites/{site_id}/email/tls/apply",
     *     summary="Apply site certificate to mail services",
     *     tags={"Email"},
     *
     *     @OA\Parameter(name="site_id", in="path", required=true, @OA\Schema(type="string")),
     *
     *     @OA\Response(response=202, description="Certificate application queued"),
     *     @OA\Response(response=404, description="Site not found")
     * )
     */
    public function applyTls(string $site_id, MailTlsService $tls): JsonResponse
    {
        $this->authorize('email.configure');
        $site = Site::where('site_id', $site_id)->firstOrFail();

        $tls->apply($site);

        return response()->json([
            'message' => 'Mail certificate queued',
            'tls' => $tls->status($site),
        ], 202);
    }

    /**
     * Install Roundcube webmail.
     *
     * @OA\Post(
     *     path="/api/sites/{site_id}/email/webmail/install",
     *     summary="Install Roundcube webmail",
     *     tags={"Email"},
     *
     *     @OA\Parameter(name="site_id", in="path", required=true, @OA\Schema(type="string")),
     *
     *     @OA\Response(response=202, description="Webmail installation queued"),
     *     @OA\Response(response=404, description="Site not found")
     * )
     */
    public function installWebmail(string $site_id): JsonResponse
    {
        $this->authorize('email.configure');
        $site = Site::where('site_id', $site_id)->firstOrFail();

        $this->emailService->installRoundcube($site);

        return response()->json([
            'message' => 'Webmail installation queued',
            'webmail_url' => "https://{$site->domain}/webmail",
        ], 202);
    }

    /**
     * Get webmail auto-login URL.
     *
     * @OA\Post(
     *     path="/api/sites/{site_id}/email/accounts/{account_id}/webmail",
     *     summary="Get webmail auto-login URL",
     *     tags={"Email"},
     *
     *     @OA\Parameter(name="site_id", in="path", required=true, @OA\Schema(type="string")),
     *     @OA\Parameter(name="account_id", in="path", required=true, @OA\Schema(type="string")),
     *
     *     @OA\RequestBody(
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="password", type="string", description="Optional account password")
     *         )
     *     ),
     *
     *     @OA\Response(response=200, description="Webmail URL generated"),
     *     @OA\Response(response=404, description="Account not found")
     * )
     */
    public function getWebmailUrl(Request $request, string $site_id, string $account_id): JsonResponse
    {
        $request->validate([
            'password' => 'nullable|string',
        ]);

        $account = EmailAccount::where('id', $account_id)
            ->whereHas('site', fn ($q) => $q->where('site_id', $site_id))
            ->firstOrFail();

        $user = $request->user();
        if (! $user instanceof User || ! $this->shares->canView($account, $user)
            || (! $user->can('email.view') && $this->shares->accessFor($account, $user) === 'none')) {
            abort(403, 'You do not have access to this mailbox.');
        }

        $webmailUrl = $this->shares->accessFor($account, $user) === 'none'
            ? $this->emailService->getWebmailUrl($account, (string) $request->password)
            : $this->emailService->getSharedWebmailUrl($account, $user);

        return response()->json([
            'message' => 'Webmail URL generated',
            'data' => [
                'webmail_url' => $webmailUrl,
                'expires_in' => 300, // 5 minutes
            ],
        ]);
    }

    /**
     * List distribution lists for a site.
     *
     * @OA\Get(
     *     path="/sites/{site_id}/email/mailing-lists",
     *     tags={"Email"},
     *     summary="List mailing lists",
     *
     *     @OA\Parameter(name="site_id", in="path", required=true),
     *
     *     @OA\Response(response=200, description="List of mailing lists")
     * )
     */
    public function indexMailingLists(string $site_id, EmailMailingListService $lists): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageEmail', $site);

        return response()->json(['lists' => $lists->getListsBySite($site)]);
    }

    /**
     * Create a distribution list.
     *
     * @OA\Post(
     *     path="/sites/{site_id}/email/mailing-lists",
     *     tags={"Email"},
     *     summary="Create mailing list",
     *
     *     @OA\Parameter(name="site_id", in="path", required=true),
     *
     *     @OA\Response(response=201, description="Mailing list created")
     * )
     */
    public function createMailingList(Request $request, string $site_id, EmailMailingListService $lists): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageEmail', $site);

        try {
            $list = $lists->createList($site, $request->all());
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $exception->errors(),
            ], 422);
        }

        return response()->json(['message' => 'Mailing list created.', 'list' => $list], 201);
    }

    /**
     * Update a distribution list.
     *
     * @OA\Patch(
     *     path="/sites/{site_id}/email/mailing-lists/{list_id}",
     *     tags={"Email"},
     *     summary="Update mailing list",
     *
     *     @OA\Parameter(name="site_id", in="path", required=true),
     *     @OA\Parameter(name="list_id", in="path", required=true),
     *
     *     @OA\Response(response=200, description="Mailing list updated")
     * )
     */
    public function updateMailingList(Request $request, string $site_id, int $list_id, EmailMailingListService $lists): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageEmail', $site);
        $list = $this->findMailingList($site, $list_id);

        try {
            $updated = $lists->updateList($site, $list, $request->all());
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $exception->errors(),
            ], 422);
        }

        return response()->json(['message' => 'Mailing list updated.', 'list' => $updated]);
    }

    /**
     * Delete a distribution list.
     *
     * @OA\Delete(
     *     path="/sites/{site_id}/email/mailing-lists/{list_id}",
     *     tags={"Email"},
     *     summary="Delete mailing list",
     *
     *     @OA\Parameter(name="site_id", in="path", required=true),
     *     @OA\Parameter(name="list_id", in="path", required=true),
     *
     *     @OA\Response(response=200, description="Mailing list deleted")
     * )
     */
    public function deleteMailingList(string $site_id, int $list_id, EmailMailingListService $lists): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageEmail', $site);
        $lists->deleteList($site, $this->findMailingList($site, $list_id));

        return response()->json(['message' => 'Mailing list deleted.']);
    }

    private function findMailingList(Site $site, int $listId): EmailMailingList
    {
        return EmailMailingList::where('id', $listId)
            ->where('site_id', $site->id)
            ->firstOrFail();
    }
}
