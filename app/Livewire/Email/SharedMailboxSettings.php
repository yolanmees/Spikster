<?php

namespace App\Livewire\Email;

use App\Models\EmailAccount;
use App\Models\Site;
use App\Models\User;
use App\Services\EmailAccountShareService;
use App\Services\EmailService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class SharedMailboxSettings extends Component
{
    public Site $site;

    public ?int $accountId = null;

    /** @var array<int, mixed> */
    public array $accounts = [];

    /** @var array<string, mixed> */
    public array $quotaUsage = [];

    public int $quota_mb = 1024;

    public bool $spam_filter = true;

    public float $spam_score = 5.0;

    public bool $antivirus = true;

    public bool $is_active = true;

    public string $subject = '';

    public string $message = '';

    public string $start_date = '';

    public string $end_date = '';

    public bool $auto_enabled = false;

    public bool $hasAutoresponder = false;

    public bool $hasDetails = false;

    public string $status = '';

    public string $error = '';

    /** @return array<string, mixed> */
    protected function filterRules(): array
    {
        return [
            'quota_mb' => 'required|integer|min:100|max:10240',
            'spam_score' => 'required|numeric|min:0|max:10',
            'spam_filter' => 'boolean',
            'antivirus' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return array<string, mixed> */
    protected function autoRules(): array
    {
        return [
            'subject' => 'required|string|max:255',
            'message' => 'required|string|max:5000',
            'start_date' => 'required|date|after_or_equal:today',
            'end_date' => 'nullable|date|after:start_date',
            'auto_enabled' => 'boolean',
        ];
    }

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        return array_merge($this->filterRules(), $this->autoRules());
    }

    /** @var array<string, string> */
    protected $messages = [
        'quota_mb.required' => 'Quota is required.',
        'quota_mb.min' => 'Quota must be at least 100 MB.',
        'quota_mb.max' => 'Quota cannot exceed 10 GB.',
        'spam_score.required' => 'Spam score is required.',
        'spam_score.min' => 'Spam score cannot be negative.',
        'spam_score.max' => 'Spam score cannot exceed 10.',
        'subject.required' => 'Subject is required.',
        'message.required' => 'Message is required.',
        'message.max' => 'Message cannot exceed 5000 characters.',
        'start_date.required' => 'Start date is required.',
        'start_date.after_or_equal' => 'Start date must be today or later.',
        'end_date.after' => 'End date must be after start date.',
    ];

    public function mount(Site $site, EmailAccountShareService $shares): void
    {
        $this->site = $site;
        $this->refreshAccounts($shares);
    }

    public function updatedAccountId(): void
    {
        $this->reset('status', 'error');
        $this->loadDetails(app(EmailService::class), app(EmailAccountShareService::class));
    }

    public function refresh(EmailService $emailService, EmailAccountShareService $shares): void
    {
        $this->refreshAccounts($shares);
        $this->loadDetails($emailService, $shares);
    }

    public function saveFilters(EmailService $emailService, EmailAccountShareService $shares): void
    {
        $account = $this->managedAccount($shares);

        if (! $account) {
            return;
        }

        $this->validate($this->filterRules(), $this->messages);

        $emailService->updateEmailAccount($account, [
            'quota_mb' => (int) $this->quota_mb,
            'spam_filter' => (bool) $this->spam_filter,
            'spam_score' => (float) $this->spam_score,
            'antivirus' => (bool) $this->antivirus,
            'active' => (bool) $this->is_active,
        ]);

        $this->loadDetails($emailService, $shares);
        $this->status = 'Mailbox settings saved.';
        $this->dispatch('mailbox-settings-saved');
    }

    public function saveAutoresponder(EmailService $emailService, EmailAccountShareService $shares): void
    {
        $account = $this->managedAccount($shares);

        if (! $account) {
            return;
        }

        $this->validate($this->autoRules(), $this->messages);

        $emailService->setAutoresponder($account, [
            'subject' => $this->subject,
            'message' => $this->message,
            'start_date' => $this->start_date,
            'end_date' => $this->end_date ?: null,
            'enabled' => (bool) $this->auto_enabled,
        ]);

        $this->loadDetails($emailService, $shares);
        $this->status = 'Autoresponder saved.';
        $this->dispatch('autoresponder-saved');
    }

    public function disableAutoresponder(EmailService $emailService, EmailAccountShareService $shares): void
    {
        $account = $this->managedAccount($shares);

        if (! $account || ! $this->hasAutoresponder) {
            return;
        }

        $emailService->setAutoresponder($account, [
            'subject' => $this->subject,
            'message' => $this->message,
            'start_date' => $this->start_date,
            'end_date' => $this->end_date ?: null,
            'enabled' => false,
        ]);

        $this->loadDetails($emailService, $shares);
        $this->status = 'Autoresponder disabled.';
    }

    private function managedAccount(EmailAccountShareService $shares): ?EmailAccount
    {
        $this->reset('status', 'error');
        $account = $this->selectedAccount();
        $user = auth()->user();

        if (! $account) {
            $this->error = 'Choose a mailbox you can manage.';

            return $account;
        }

        if (! $user instanceof User || ! $shares->canManage($account, $user)) {
            abort(403);
        }

        return $account;
    }

    private function selectedAccount(): ?EmailAccount
    {
        $id = (int) $this->accountId;

        if ($id <= 0) {
            return null;
        }

        foreach ($this->accounts as $account) {
            if ($account['id'] === $id) {
                return EmailAccount::find($id);
            }
        }

        return null;
    }

    private function refreshAccounts(EmailAccountShareService $shares): void
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            $this->accounts = [];
            $this->clearDetails();

            return;
        }

        $ids = $shares->manageableAccountIds($this->site, $user);
        $this->accounts = EmailAccount::whereIn('id', $ids)
            ->orderBy('email')
            ->get()
            ->map(fn (EmailAccount $account) => ['id' => $account->id, 'email' => $account->email])
            ->all();

        if ($this->selectedAccount() === null) {
            $this->accountId = null;
            $this->clearDetails();
        }
    }

    private function loadDetails(EmailService $emailService, EmailAccountShareService $shares): void
    {
        $account = $this->selectedAccount();
        $user = auth()->user();

        if (! $account || ! $user instanceof User || ! $shares->canManage($account, $user)) {
            $this->clearDetails();

            return;
        }

        $this->quotaUsage = $emailService->getQuotaUsage($account);
        $this->quota_mb = $account->quota_mb;
        $this->spam_filter = (bool) $account->spam_filter;
        $this->spam_score = (float) $account->spam_score;
        $this->antivirus = (bool) $account->antivirus;
        $this->is_active = (bool) $account->active;

        $autoresponder = $account->autoresponder()->first();
        $this->hasAutoresponder = $autoresponder !== null;

        if ($autoresponder === null) {
            $this->auto_enabled = false;
            $this->subject = '';
            $this->message = '';
            $this->start_date = '';
            $this->end_date = '';
        } else {
            $this->auto_enabled = (bool) $autoresponder->enabled;
            $this->subject = (string) $autoresponder->subject;
            $this->message = (string) $autoresponder->message;
            $this->start_date = $autoresponder->start_date?->format('Y-m-d') ?? '';
            $this->end_date = $autoresponder->end_date?->format('Y-m-d') ?? '';
        }

        $this->hasDetails = true;
    }

    private function clearDetails(): void
    {
        $this->quotaUsage = [];
        $this->hasAutoresponder = false;
        $this->hasDetails = false;
        $this->auto_enabled = false;
    }

    public function render(): View
    {
        return view('livewire.email.shared-mailbox-settings');
    }
}
