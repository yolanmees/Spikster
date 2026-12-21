<?php

namespace App\Livewire\Backup;

use App\Models\User;
use App\Services\RestoreAllSitesService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class RestoreAllSites extends Component
{
    public bool $restoreFiles = true;

    public bool $restoreDatabase = true;

    public bool $confirmed = false;

    /** @var array<int, array<string, string>> */
    public array $preview = [];

    /** @var array<int, array<string, string>> */
    public array $results = [];

    public string $message = '';

    public bool $messageOk = false;

    public function mount(): void
    {
        Gate::authorize('backup.view');
        $this->refreshPreview();
    }

    public function updatedRestoreFiles(): void
    {
        $this->changedSelection();
    }

    public function updatedRestoreDatabase(): void
    {
        $this->changedSelection();
    }

    public function restoreAll(): void
    {
        Gate::authorize('backup.view');

        if (! $this->confirmed) {
            $this->messageOk = false;
            $this->message = 'Tick the confirmation box first.';

            return;
        }

        if (! $this->restoreFiles && ! $this->restoreDatabase) {
            $this->messageOk = false;
            $this->message = 'Pick files or the database to restore.';

            return;
        }

        $outcome = app(RestoreAllSitesService::class)->restoreAll(
            $this->currentUser(),
            $this->restoreFiles,
            $this->restoreDatabase
        );

        $this->results = $outcome['results'];
        $this->message = "Queued restore for {$outcome['queued']} sites. Skipped {$outcome['skipped']}.";
        $this->messageOk = true;
        $this->confirmed = false;
        $this->dispatch('sites-restore-all');
    }

    public function render(): View
    {
        return view('livewire.backup.restore-all-sites');
    }

    private function changedSelection(): void
    {
        $this->results = [];
        $this->message = '';
        $this->refreshPreview();
    }

    private function refreshPreview(): void
    {
        $this->preview = app(RestoreAllSitesService::class)->preview(
            $this->currentUser(),
            $this->restoreFiles,
            $this->restoreDatabase
        );
    }

    private function currentUser(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }
}
