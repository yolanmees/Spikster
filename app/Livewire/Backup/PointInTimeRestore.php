<?php

namespace App\Livewire\Backup;

use App\Models\Site;
use App\Models\User;
use App\Services\PointInTimeRestoreService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class PointInTimeRestore extends Component
{
    public Site $site;

    public string $targetTime = '';

    public string $password = '';

    public bool $confirmed = false;

    /** @var array{backup_id: string, backup_at: string, status: string, reason: string} */
    public array $preview = [
        'backup_id' => '',
        'backup_at' => '',
        'status' => 'none',
        'reason' => '',
    ];

    public string $message = '';

    public bool $messageOk = false;

    public function mount(Site $site): void
    {
        Gate::authorize('manageBackups', $site);
        $this->site = $site;
        $this->targetTime = now()->format('Y-m-d\TH:i');
        $this->refreshPreview();
    }

    public function updatedTargetTime(): void
    {
        $this->confirmed = false;
        $this->message = '';
        $this->refreshPreview();
    }

    public function restore(): void
    {
        Gate::authorize('manageBackups', $this->site);

        if (! $this->confirmed) {
            $this->fail('Tick the confirmation box first.');

            return;
        }

        $target = $this->parsedTarget();
        if (! $target) {
            $this->fail('Pick a valid date and time.');

            return;
        }

        $preview = app(PointInTimeRestoreService::class)->preview(
            $this->currentUser(), $this->site, $target
        );

        if ($preview['status'] !== 'ready') {
            $this->preview = $preview;
            $this->fail($preview['reason']);

            return;
        }

        $queued = app(PointInTimeRestoreService::class)->restore(
            $this->currentUser(), $this->site, $target, $this->password
        );

        if (! $queued) {
            $this->fail('The database restore could not be queued.');

            return;
        }

        $this->messageOk = true;
        $this->message = "Database restore queued from backup #{$preview['backup_id']}.";
        $this->confirmed = false;
        $this->dispatch('site-database-point-in-time-restore');
    }

    public function render()
    {
        return view('livewire.backup.point-in-time-restore');
    }

    private function refreshPreview(): void
    {
        $target = $this->parsedTarget();
        $this->preview = $target
            ? app(PointInTimeRestoreService::class)->preview($this->currentUser(), $this->site, $target)
            : [
                'backup_id' => '',
                'backup_at' => '',
                'status' => 'none',
                'reason' => 'Pick a valid date and time.',
            ];
    }

    private function parsedTarget(): ?Carbon
    {
        if (! Carbon::hasFormat($this->targetTime, 'Y-m-d\TH:i')) {
            return null;
        }

        return Carbon::createFromFormat('!Y-m-d\TH:i', $this->targetTime) ?: null;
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
