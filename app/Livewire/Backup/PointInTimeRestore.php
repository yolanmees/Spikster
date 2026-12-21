<?php

namespace App\Livewire\Backup;

use App\Models\Site;
use App\Models\User;
use App\Services\PointInTimeRestoreService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class PointInTimeRestore extends Component
{
    public Site $site;

    public string $targetTime = '';

    public string $password = '';

    public bool $replayLogs = false;

    public bool $confirmed = false;

    /** @var array{backup_id: string, backup_at: string, replay_to: string, status: string, reason: string} */
    public array $preview = [
        'backup_id' => '',
        'backup_at' => '',
        'replay_to' => '',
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

    public function updatedReplayLogs(): void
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
            $this->currentUser(), $this->site, $target, $this->replayLogs
        );

        if ($preview['status'] !== 'ready') {
            $this->preview = $preview;
            $this->fail($preview['reason']);

            return;
        }

        $queued = app(PointInTimeRestoreService::class)->restore(
            $this->currentUser(), $this->site, $target, $this->password, $this->replayLogs
        );

        if (! $queued) {
            $this->fail('The database restore could not be queued.');

            return;
        }

        $this->messageOk = true;
        $this->message = $this->replayLogs
            ? "Database restore queued from backup #{$preview['backup_id']} with log replay to {$preview['replay_to']}."
            : "Database restore queued from backup #{$preview['backup_id']}.";
        $this->confirmed = false;
        $this->dispatch('site-database-point-in-time-restore');
    }

    public function render(): View
    {
        return view('livewire.backup.point-in-time-restore');
    }

    private function refreshPreview(): void
    {
        $target = $this->parsedTarget();
        $this->preview = $target
            ? app(PointInTimeRestoreService::class)->preview($this->currentUser(), $this->site, $target, $this->replayLogs)
            : [
                'backup_id' => '',
                'backup_at' => '',
                'replay_to' => '',
                'status' => 'none',
                'reason' => 'Pick a valid date and time.',
            ];
    }

    private function parsedTarget(): ?Carbon
    {
        foreach (['!Y-m-d\TH:i:s', '!Y-m-d\TH:i'] as $format) {
            try {
                $parsed = Carbon::createFromFormat($format, $this->targetTime);
            } catch (\Throwable) {
                continue;
            }

            if ($parsed && $parsed->format(ltrim($format, '!')) === $this->targetTime) {
                return $parsed;
            }
        }

        return null;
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
