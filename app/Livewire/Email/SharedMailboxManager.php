<?php

namespace App\Livewire\Email;

use App\Models\EmailAccount;
use App\Models\Site;
use App\Models\User;
use App\Services\EmailAccountShareService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class SharedMailboxManager extends Component
{
    public Site $site;

    public ?int $accountId = null;

    public string $userEmail = '';

    public string $access = 'read';

    public bool $canManage = false;

    /** @var array<int, array{id: int, email: string}> */
    public array $accounts = [];

    /** @var array<int, array{id: int, name: string, email: string, access: string}> */
    public array $shares = [];

    /** @var array<int, array{email: string, access: string}> */
    public array $myMailboxes = [];

    public string $message = '';

    public string $error = '';

    public function mount(Site $site, EmailAccountShareService $shares): void
    {
        $this->site = $site;
        $user = auth()->user();
        $this->canManage = $user instanceof User && Gate::forUser($user)->allows('manageEmail', $site);
        $this->refresh($shares);
    }

    public function updatedAccountId(): void
    {
        $this->refresh(app(EmailAccountShareService::class));
    }

    public function grant(EmailAccountShareService $shares): void
    {
        $this->authorize('manageEmail', $this->site);
        $this->reset('message', 'error');

        $account = $this->selectedAccount();
        $user = auth()->user();

        if (! $account || ! $user instanceof User) {
            $this->error = 'Choose a mailbox first.';

            return;
        }

        try {
            $shares->grant($user, $account, $this->userEmail, $this->access);
        } catch (ValidationException $exception) {
            $errors = $exception->errors();
            $first = reset($errors);
            $this->error = is_array($first) && $first !== [] ? (string) reset($first) : 'Invalid access.';

            return;
        }

        $this->refresh($shares);
        $this->message = 'Mailbox access saved.';
        $this->reset('userEmail');
    }

    public function revoke(int $id, EmailAccountShareService $shares): void
    {
        $this->authorize('manageEmail', $this->site);
        $this->reset('message', 'error');

        $account = $this->selectedAccount();
        $user = auth()->user();

        if (! $account || ! $user instanceof User) {
            $this->error = 'Choose a mailbox first.';

            return;
        }

        $shares->revoke($user, $account, $id);
        $this->refresh($shares);
        $this->message = 'Mailbox access removed.';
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

    private function refresh(EmailAccountShareService $shares): void
    {
        $this->reset('message', 'error');
        $user = auth()->user();

        if (! $user instanceof User) {
            $this->accounts = [];
            $this->shares = [];
            $this->myMailboxes = [];

            return;
        }

        $visible = $shares->visibleAccounts($this->site, $user);
        $this->accounts = $visible
            ->map(fn (EmailAccount $account) => ['id' => $account->id, 'email' => $account->email])
            ->all();

        if ($this->canManage) {
            $this->myMailboxes = [];
            $account = $this->selectedAccount();
            $this->shares = $account ? $shares->listForAccount($account) : [];

            return;
        }

        $this->shares = [];
        $this->myMailboxes = $visible
            ->map(fn (EmailAccount $account) => [
                'email' => $account->email,
                'access' => $shares->accessFor($account, $user),
            ])
            ->all();
    }

    public function render(): View
    {
        return view('livewire.email.shared-mailbox-manager');
    }
}
