<?php

namespace App\Livewire\Backup;

use App\Models\Backup;
use App\Models\Site;
use App\Services\BackupService;
use App\Services\DaemonService;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

class BackupsTable extends Component
{
    use WithPagination;

    public Site $site;

    public ?Backup $selectedBackup = null;

    public bool $showRestoreModal = false;

    public bool $showDeleteModal = false;

    public bool $deleteFile = false;

    public string $integrityMessage = '';

    public bool $integrityOk = false;

    public bool $restoreDatabase = true;

    public bool $restoreFiles = true;

    public string $restoreMessage = '';

    // Filters
    public string $filterType = '';

    public string $filterStatus = '';

    public string $search = '';

    /** @var array<string, mixed> */
    protected $queryString = [
        'filterType' => ['except' => ''],
        'filterStatus' => ['except' => ''],
        'search' => ['except' => ''],
    ];

    public function mount(Site $site): void
    {
        $this->site = $site;
    }

    public function render(): View
    {
        $backups = Backup::where('site_id', $this->site->site_id)
            ->with(['backupSchedule', 'server'])
            ->when($this->filterType, function ($query) {
                $query->where('type', $this->filterType);
            })
            ->when($this->filterStatus, function ($query) {
                $query->where('status', $this->filterStatus);
            })
            ->when($this->search, function ($query) {
                $query->where(function ($q) {
                    $q->where('filename', 'like', '%'.$this->search.'%')
                        ->orWhere('type', 'like', '%'.$this->search.'%');
                });
            })
            ->orderBy('created_at', 'desc')
            ->paginate(15);

        $stats = $this->getBackupStats();

        return view('livewire.backup.backups-table', [
            'backups' => $backups,
            'stats' => $stats,
        ]);
    }

    /** @return array<string, mixed> */
    public function getBackupStats(): array
    {
        $backupService = app(BackupService::class);

        return $backupService->getBackupStats($this->site);
    }

    public function createFullBackup(): void
    {
        $backupService = app(BackupService::class);
        $backupService->createFullBackup($this->site, [
            'include_database' => true,
            'include_files' => true,
            'include_email' => false,
        ]);

        $this->dispatch('backup-created');
        session()->flash('message', 'Full backup queued successfully!');
    }

    public function createDatabaseBackup(): void
    {
        $backupService = app(BackupService::class);
        $backupService->createDatabaseBackup($this->site);

        $this->dispatch('backup-created');
        session()->flash('message', 'Database backup queued successfully!');
    }

    public function openRestoreModal(int|string $backupId): void
    {
        $this->authorize('manageBackups', $this->site);

        /** @var Backup|null $backup */
        $backup = Backup::where('site_id', $this->site->site_id)->find($backupId);
        $this->selectedBackup = $backup;
        $this->reset('restoreMessage');
        $this->restoreDatabase = (bool) $this->selectedBackup?->includes_database;
        $this->restoreFiles = (bool) $this->selectedBackup?->includes_files;
        if (! $this->restoreDatabase && ! $this->restoreFiles) {
            $this->restoreDatabase = true;
        }
        $this->showRestoreModal = true;
    }

    public function closeRestoreModal(): void
    {
        $this->showRestoreModal = false;
        $this->selectedBackup = null;
    }

    public function openDeleteModal(int|string $backupId): void
    {
        /** @var Backup|null $backup */
        $backup = Backup::where('site_id', $this->site->site_id)->find($backupId);
        $this->selectedBackup = $backup;
        $this->showDeleteModal = true;
        $this->deleteFile = false;
    }

    public function closeDeleteModal(): void
    {
        $this->showDeleteModal = false;
        $this->selectedBackup = null;
        $this->deleteFile = false;
    }

    public function confirmRestore(): mixed
    {
        $this->authorize('manageBackups', $this->site);

        if (! $this->selectedBackup || ! $this->selectedBackup->isComplete()
            || $this->selectedBackup->site_id !== $this->site->site_id) {
            $this->restoreMessage = 'Only a finished backup from this site can be restored.';

            return redirect()->back();
        }

        if (! $this->restoreDatabase && ! $this->restoreFiles) {
            $this->restoreMessage = 'Pick files or the database to restore.';

            return null;
        }

        if (($this->restoreDatabase && ! $this->selectedBackup->includes_database)
            || ($this->restoreFiles && ! $this->selectedBackup->includes_files)) {
            $this->restoreMessage = 'This backup does not contain the chosen parts.';

            return null;
        }

        $backupService = app(BackupService::class);
        if (! $backupService->restoreBackup($this->selectedBackup, [
            'restore_database' => $this->restoreDatabase,
            'restore_files' => $this->restoreFiles,
        ])) {
            $this->restoreMessage = 'Backup restore could not be queued.';

            return null;
        }

        $this->closeRestoreModal();
        $this->dispatch('backup-restored');
        session()->flash('message', 'Backup restore queued successfully!');

        return null;
    }

    public function confirmDelete(): void
    {
        if (! $this->selectedBackup) {
            return;
        }

        $backupService = app(BackupService::class);
        $backupService->deleteBackup($this->selectedBackup, $this->deleteFile);

        $this->closeDeleteModal();
        $this->dispatch('backup-deleted');
        session()->flash('message', 'Backup deleted successfully!');
    }

    public function downloadBackup(int|string $backupId): mixed
    {
        /** @var Backup|null $backup */
        $backup = Backup::where('site_id', $this->site->site_id)->find($backupId);

        if (! $backup || ! $backup->isComplete()) {
            session()->flash('error', 'Backup file not available for download');

            return null;
        }

        // Redirect to download route
        return redirect()->route('backups.download', ['backup' => $backupId]);
    }

    public function checkIntegrity(int|string $backupId): void
    {
        $this->authorize('manageBackups', $this->site);

        $this->reset('integrityMessage', 'integrityOk');

        /** @var Backup|null */
        $backup = Backup::where('site_id', $this->site->site_id)->find($backupId);

        if (! $backup || ! $backup->isComplete()) {
            $this->integrityMessage = 'Only a finished backup from this site can be checked.';

            return;
        }

        if ($backup->storage_location !== 'local') {
            $this->integrityMessage = 'Only local backups can be checked here.';

            return;
        }

        if (! $backup->checksum || ! $backup->filepath) {
            $this->integrityMessage = 'This backup has no saved checksum.';

            return;
        }

        try {
            $result = app(DaemonService::class)->checkBackupChecksum($backup->filepath);
            $actual = (string) ($result['output'] ?? '');

            if (($result['success'] ?? false) && hash_equals($backup->checksum, $actual)) {
                $this->integrityOk = true;
                $this->integrityMessage = 'Backup integrity is valid.';

                return;
            }

            $this->integrityMessage = 'Backup integrity check failed. Do not restore this backup.';
        } catch (Throwable) {
            $this->integrityMessage = 'Backup integrity could not be checked right now.';
        }
    }

    public function resetFilters(): void
    {
        $this->filterType = '';
        $this->filterStatus = '';
        $this->search = '';
        $this->resetPage();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingFilterType(): void
    {
        $this->resetPage();
    }

    public function updatingFilterStatus(): void
    {
        $this->resetPage();
    }
}
