<?php

namespace App\Livewire\Backup;

use App\Models\Backup;
use App\Models\Site;
use App\Models\User;
use App\Services\RestoreToOtherServerService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class RestoreToOtherServer extends Component
{
    public Site $site;

    public string $backupId = '';

    public string $targetSiteId = '';

    public bool $restoreFiles = true;

    public bool $restoreDatabase = true;

    public bool $confirmed = false;

    public string $password = '';

    public string $message = '';

    public bool $messageOk = false;

    /** @var array<int, array<string, string>> */
    public array $backups = [];

    /** @var array<int, array<string, string>> */
    public array $targets = [];

    public function mount(Site $site): void
    {
        $this->authorize('manageBackups', $site);
        $this->site = $site;

        $this->backups = Backup::where('site_id', $site->site_id)
            ->where('status', 'completed')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (Backup $backup): array => [
                'id' => (string) $backup->id,
                'label' => '#'.$backup->id.' '.($backup->type ?: 'backup').' '.($backup->created_at?->format('d-m-Y H:i') ?? ''),
            ])
            ->all();

        $this->targets = app(RestoreToOtherServerService::class)->targets($this->currentUser(), $site);
    }

    public function restoreToOtherServer(): void
    {
        $this->authorize('manageBackups', $this->site);

        if (! $this->confirmed) {
            $this->fail('Tick the confirmation box first.');

            return;
        }

        if ($this->backupId === '' || $this->targetSiteId === '') {
            $this->fail('Pick a backup and a target site.');

            return;
        }

        if (! $this->restoreFiles && ! $this->restoreDatabase) {
            $this->fail('Pick files or the database to restore.');

            return;
        }

        $backup = Backup::where('site_id', $this->site->site_id)->findOrFail($this->backupId);
        $target = Site::where('site_id', $this->targetSiteId)->firstOrFail();

        $queued = app(RestoreToOtherServerService::class)->restore(
            $backup,
            $target,
            $this->restoreFiles,
            $this->restoreDatabase,
            $this->password,
            $this->currentUser()
        );

        if (! $queued) {
            $this->fail('Backup cannot be restored to that server.');

            return;
        }

        $this->message = "Backup restore queued for {$target->domain}.";
        $this->messageOk = true;
        $this->confirmed = false;
        $this->dispatch('backup-restored-to-other-server');
    }

    public function render(): View
    {
        return view('livewire.backup.restore-to-other-server');
    }

    private function fail(string $message): void
    {
        $this->messageOk = false;
        $this->message = $message;
    }

    private function currentUser(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }
}
