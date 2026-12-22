<?php

namespace App\Livewire\Email;

use App\Models\EmailAccount;
use App\Models\Site;
use App\Models\User;
use App\Services\EmailAccountShareService;
use App\Services\EmailService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

class EmailAccountsTable extends Component
{
    use WithPagination;

    public Site $site;

    public string $search = '';

    public string $sortField = 'created_at';

    public string $sortDirection = 'desc';

    public string $filterActive = '';

    public bool $confirmingDeletion = false;

    public ?string $accountToDelete = null;

    public bool $showCreateModal = false;

    public bool $showEditModal = false;

    public ?string $editingAccount = null;

    /**
     * Mount the component.
     */
    public function mount(Site $site): void
    {
        $this->site = $site;
    }

    /**
     * Render the component.
     */
    public function render(EmailService $emailService, EmailAccountShareService $shares): View
    {
        $user = auth()->user();
        $canManage = $user instanceof User && Gate::forUser($user)->allows('manageEmail', $this->site);
        $manageableIds = $user instanceof User
            ? $shares->manageableAccountIds($this->site, $user)
            : [];

        $accounts = $this->site->emailAccounts()
            ->with(['quotaUsage', 'aliases'])
            ->when($user instanceof User && ! $canManage, function ($query) use ($shares, $user) {
                /** @var User $user */
                $query->whereIn('id', $shares->visibleAccountIds($this->site, $user));
            })
            ->when($this->search, function ($query) {
                $query->where(function ($q) {
                    $q->where('email', 'like', '%'.$this->search.'%')
                        ->orWhere('username', 'like', '%'.$this->search.'%');
                });
            })
            ->when($this->filterActive !== '', function ($query) {
                $query->where('is_active', $this->filterActive);
            })
            ->orderBy($this->sortField, $this->sortDirection)
            ->paginate(10);

        // Enrich accounts with quota usage
        $quotaInfo = [];
        foreach ($accounts as $account) {
            $quotaInfo[$account->id] = $emailService->getQuotaUsage($account);
        }

        return view('livewire.email.email-accounts-table', [
            'accounts' => $accounts,
            'quotaInfo' => $quotaInfo,
            'canManage' => $canManage,
            'manageableIds' => $manageableIds,
        ]);
    }

    /**
     * Update search query.
     */
    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * Update active filter.
     */
    public function updatedFilterActive(): void
    {
        $this->resetPage();
    }

    /**
     * Sort by field.
     */
    public function sortBy(string $field): void
    {
        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = 'asc';
        }
    }

    /**
     * Show create modal.
     */
    public function create(): void
    {
        if (! $this->mayChange()) {
            session()->flash('error', 'You may not manage mailboxes on this site.');

            return;
        }

        $this->showCreateModal = true;
    }

    /**
     * Show edit modal.
     */
    public function edit(string $accountId): void
    {
        if (! $this->mayChange($accountId)) {
            return;
        }

        $this->editingAccount = $accountId;
        $this->showEditModal = true;
    }

    /**
     * Close modals.
     */
    public function closeModals(): void
    {
        $this->showCreateModal = false;
        $this->showEditModal = false;
        $this->editingAccount = null;
    }

    /**
     * Confirm account deletion.
     */
    public function confirmDelete(string $accountId): void
    {
        if (! $this->mayChange($accountId)) {
            return;
        }

        $this->confirmingDeletion = true;
        $this->accountToDelete = $accountId;
    }

    /**
     * Cancel deletion.
     */
    public function cancelDelete(): void
    {
        $this->confirmingDeletion = false;
        $this->accountToDelete = null;
    }

    /**
     * Delete an email account.
     */
    public function delete(EmailService $emailService): void
    {
        if (! $this->accountToDelete || ! $this->mayChange($this->accountToDelete)) {
            return;
        }

        $account = EmailAccount::find($this->accountToDelete);
        if (! $account) {
            return;
        }

        try {
            $emailService->deleteEmailAccount($account);

            session()->flash('success', 'Email account deleted successfully.');

            $this->dispatch('email-account-deleted');
        } catch (\Exception $e) {
            session()->flash('error', 'Error deleting email account: '.$e->getMessage());
        } finally {
            $this->cancelDelete();
        }
    }

    /**
     * Toggle account active status.
     */
    public function toggleActive(string $accountId, EmailService $emailService): void
    {
        if (! $this->mayChange($accountId)) {
            return;
        }

        try {
            $account = EmailAccount::find($accountId);

            if (! $account) {
                session()->flash('error', 'Email account not found.');

                return;
            }

            $emailService->updateEmailAccount($account, [
                'is_active' => ! $account->active,
            ]);

            session()->flash('success', 'Email account '.($account->active ? 'disabled' : 'enabled').' successfully.');

            $this->dispatch('email-account-updated');
        } catch (\Exception $e) {
            session()->flash('error', 'Error updating email account: '.$e->getMessage());
        }
    }

    private function mayChange(?string $accountId = null): bool
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return true;
        }

        $shares = app(EmailAccountShareService::class);

        if ($accountId === null) {
            return Gate::forUser($user)->allows('manageEmail', $this->site);
        }

        $account = EmailAccount::find($accountId);

        return $account !== null
            && $account->site_id === $this->site->id
            && $shares->canManage($account, $user);
    }

    /**
     * Refresh the component when an account is created.
     */
    #[On('email-account-created')]
    public function refresh(): void
    {
        $this->closeModals();
        // Component will auto-refresh
    }

    /**
     * Refresh the component when an account is updated.
     */
    #[On('email-account-updated')]
    public function refreshUpdated(): void
    {
        $this->closeModals();
        // Component will auto-refresh
    }
}
