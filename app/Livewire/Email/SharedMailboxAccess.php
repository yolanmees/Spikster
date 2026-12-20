<?php

namespace App\Livewire\Email;

use App\Models\EmailAccount;
use App\Models\Site;
use App\Models\User;
use App\Services\EmailAccountShareService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class SharedMailboxAccess extends Component
{
    public Site $site;

    public ?int $accountId = null;

    /** @var array<int, array{id: int, email: string}> */
    public array $mailboxes = [];

    /** @var array<string, mixed> */
    public array $settings = [];

    public string $message = '';

    public string $error = '';

    public function mount(Site $site, EmailAccountShareService $shares): void
    {
        $this->site = $site;
        $this->refresh($shares);
    }

    public function updatedAccountId(): void
    {
        $this->refresh(app(EmailAccountShareService::class));
    }

    public function open(EmailAccountShareService $shares): void
    {
        $this->reset('message', 'error');
        $account = $this->selectedAccount();
        $user = auth()->user();

        if (! $account || ! $user instanceof User || ! $shares->canView($account, $user)) {
            $this->error = 'Choose a mailbox shared with you.';

            return;
        }

        $this->settings = $shares->clientSettings($account, $user);
        $this->message = 'Use your panel password with the login name below.';
    }

    private function selectedAccount(): ?EmailAccount
    {
        $id = (int) $this->accountId;

        if ($id <= 0) {
            return null;
        }

        foreach ($this->mailboxes as $mailbox) {
            if ($mailbox['id'] === $id) {
                return EmailAccount::find($id);
            }
        }

        return null;
    }

    private function refresh(EmailAccountShareService $shares): void
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            $this->mailboxes = [];
            $this->settings = [];

            return;
        }

        $this->mailboxes = $shares->visibleAccounts($this->site, $user)
            ->map(fn (EmailAccount $account) => ['id' => $account->id, 'email' => $account->email])
            ->all();
    }

    public function render(): View
    {
        return view('livewire.email.shared-mailbox-access');
    }
}
