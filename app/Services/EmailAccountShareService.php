<?php

namespace App\Services;

use App\Jobs\Email\DeleteMailboxAclSSH;
use App\Jobs\Email\SetMailboxAclSSH;
use App\Jobs\Email\SetMasterPasswordSSH;
use App\Models\EmailAccount;
use App\Models\EmailAccountShare;
use App\Models\Site;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class EmailAccountShareService
{
    private const MAX_SHARES = 25;

    /**
     * Shares for one mailbox, newest first.
     *
     * @return Collection<int, EmailAccountShare>
     */
    public function sharesFor(EmailAccount $account): Collection
    {
        return EmailAccountShare::where('email_account_id', $account->id)
            ->with('user')
            ->orderBy('id')
            ->get();
    }

    /**
     * Plain rows for a Livewire table.
     *
     * @return array<int, array{id: int, name: string, email: string, access: string}>
     */
    public function listForAccount(EmailAccount $account): array
    {
        return $this->sharesFor($account)
            ->map(fn (EmailAccountShare $share) => [
                'id' => $share->id,
                'name' => $share->user instanceof User ? $share->user->name : '',
                'email' => $share->user instanceof User ? $share->user->email : '',
                'access' => $share->access,
            ])
            ->values()
            ->all();
    }

    /**
     * Give a panel user access to one mailbox.
     *
     * @throws ValidationException
     */
    public function grant(User $actor, EmailAccount $account, string $email, string $access): EmailAccountShare
    {
        Gate::forUser($actor)->authorize('manageEmail', $account->site);

        $email = strtolower(trim($email));
        $access = strtolower(trim($access));

        $validator = Validator::make([
            'email' => $email,
            'access' => $access,
        ], [
            'email' => ['required', 'email', 'max:255'],
            'access' => ['required', 'in:read,manage'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if (! $user) {
            throw ValidationException::withMessages([
                'email' => ['No panel user has this email address.'],
            ]);
        }

        if ($user->id === $actor->id || $account->site?->server?->user_id === $user->id) {
            throw ValidationException::withMessages([
                'email' => ['This user already has full access to the mailbox.'],
            ]);
        }

        $exists = EmailAccountShare::where('email_account_id', $account->id)
            ->where('user_id', $user->id)
            ->exists();
        $count = EmailAccountShare::where('email_account_id', $account->id)->count();

        if (! $exists && $count >= self::MAX_SHARES) {
            throw ValidationException::withMessages([
                'email' => ['This mailbox already has the maximum number of shared users.'],
            ]);
        }

        $share = EmailAccountShare::updateOrCreate(
            ['email_account_id' => $account->id, 'user_id' => $user->id],
            ['access' => $access]
        );

        $this->applyAcl($share);
        if ($account->site) {
            $this->syncMasterPassword($account->site, $user);
        }

        return $share;
    }

    /**
     * Remove one shared user from a mailbox.
     */
    public function revoke(User $actor, EmailAccount $account, int $shareId): void
    {
        Gate::forUser($actor)->authorize('manageEmail', $account->site);

        $share = EmailAccountShare::where('email_account_id', $account->id)
            ->where('id', $shareId)
            ->firstOrFail();
        $delegate = $share->user;
        $share->delete();

        $site = $account->site;
        if ($site && $site->server) {
            DeleteMailboxAclSSH::dispatch(
                $site->server,
                strtolower($account->email),
                strtolower($delegate instanceof User ? $delegate->email : '')
            );
        }
    }

    /**
     * Whether a user may see the mailbox in the panel.
     */
    public function canView(EmailAccount $account, User $user): bool
    {
        return $this->isManager($account->site, $user)
            || EmailAccountShare::where('email_account_id', $account->id)
                ->where('user_id', $user->id)
                ->exists();
    }

    /**
     * Whether a user may change the mailbox in the panel.
     */
    public function canManage(EmailAccount $account, User $user): bool
    {
        return $this->isManager($account->site, $user)
            || EmailAccountShare::where('email_account_id', $account->id)
                ->where('user_id', $user->id)
                ->where('access', 'manage')
                ->exists();
    }

    /**
     * Access level for one mailbox and user.
     */
    public function accessFor(EmailAccount $account, User $user): string
    {
        if ($this->isManager($account->site, $user)) {
            return 'manage';
        }

        $share = EmailAccountShare::where('email_account_id', $account->id)
            ->where('user_id', $user->id)
            ->first();

        return $share === null ? 'none' : $share->access;
    }

    /**
     * Accounts on a site that a user may see.
     *
     * @return Collection<int, EmailAccount>
     */
    public function visibleAccounts(Site $site, User $user): Collection
    {
        $query = EmailAccount::where('site_id', $site->id);

        if (! $this->isManager($site, $user)) {
            $ids = EmailAccountShare::where('user_id', $user->id)
                ->whereHas('account', fn ($q) => $q->where('site_id', $site->id))
                ->pluck('email_account_id')
                ->all();

            $query->whereIn('id', $ids);
        }

        return $query->orderBy('email')->get();
    }

    /**
     * Ids a user may see on a site.
     *
     * @return array<int, int>
     */
    public function visibleAccountIds(Site $site, User $user): array
    {
        return $this->visibleAccounts($site, $user)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * Ids a user may change on a site.
     *
     * @return array<int, int>
     */
    public function manageableAccountIds(Site $site, User $user): array
    {
        if ($this->isManager($site, $user)) {
            return EmailAccount::where('site_id', $site->id)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        }

        return EmailAccountShare::where('user_id', $user->id)
            ->where('access', 'manage')
            ->whereHas('account', fn ($q) => $q->where('site_id', $site->id))
            ->pluck('email_account_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * Login name a delegate uses in webmail and IMAP clients.
     *
     * Dovecot master users log in as owner*delegate with their own password.
     */
    public function webmailLogin(EmailAccount $account, User $user): string
    {
        return strtolower($account->email).'*'.strtolower($user->email);
    }

    /**
     * Details for setting up a shared mailbox in a mail client.
     *
     * @return array{username: string, imap_host: string, imap_port: int, smtp_host: string, smtp_port: int}
     */
    public function clientSettings(EmailAccount $account, User $user): array
    {
        return [
            'username' => $this->webmailLogin($account, $user),
            'imap_host' => 'localhost',
            'imap_port' => 993,
            'smtp_host' => 'localhost',
            'smtp_port' => 587,
        ];
    }

    /**
     * Reapply every share of a mailbox after a Dovecot reload or restore.
     */
    public function syncAccount(EmailAccount $account): void
    {
        $site = $account->site;

        if (! $site) {
            return;
        }

        foreach ($this->sharesFor($account) as $share) {
            $this->applyAcl($share);
            $this->syncMasterPassword($site, $share->user);
        }
    }

    private function applyAcl(EmailAccountShare $share): void
    {
        $account = $share->account;

        if (! $account || ! $account->site || ! $account->site->server || ! $share->user) {
            return;
        }

        SetMailboxAclSSH::dispatch(
            $account->site->server,
            strtolower($account->email),
            strtolower($share->user->email),
            $share->access
        );
    }

    private function syncMasterPassword(?Site $site, ?User $user): void
    {
        if (! $site || ! $user) {
            return;
        }

        $hash = $user->getAuthPassword();

        if (! str_starts_with($hash, '$2')) {
            return;
        }

        if (! $site->server) {
            return;
        }

        SetMasterPasswordSSH::dispatch(
            $site->server,
            strtolower($user->email),
            '{BCRYPT}'.$hash
        );
    }

    private function isManager(?Site $site, User $user): bool
    {
        if (! $site) {
            return false;
        }

        return Gate::forUser($user)->allows('manageEmail', $site);
    }
}
