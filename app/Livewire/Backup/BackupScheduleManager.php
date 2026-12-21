<?php

namespace App\Livewire\Backup;

use App\Models\BackupSchedule;
use App\Models\Site;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Component;

class BackupScheduleManager extends Component
{
    public Site $site;

    /** @var Collection<int, BackupSchedule> */
    public $schedules;

    /** @return array<string, string> */
    protected function getListeners(): array
    {
        return [
            'restore-schedule' => 'restoreSchedule',
        ];
    }

    public function mount(Site $site): void
    {
        $this->site = $site;
        $this->loadSchedules();
    }

    public function render(): View
    {
        return view('livewire.backup.backup-schedule-manager');
    }

    public function loadSchedules(): void
    {
        $this->schedules = BackupSchedule::where('site_id', $this->site->id)
            ->with('backups')
            ->orderBy('created_at', 'desc')
            ->get();
    }

    public function toggleSchedule(int $scheduleId): void
    {
        $schedule = BackupSchedule::where('site_id', $this->site->id)->find($scheduleId);

        if ($schedule) {
            $schedule->is_active = ! $schedule->is_active;
            $schedule->save();

            if ($schedule->is_active) {
                $schedule->calculateNextRun();
            }

            $this->loadSchedules();
            $this->dispatch('notify',
                message: 'Schedule '.($schedule->is_active ? 'enabled' : 'disabled'),
                type: 'success',
            );
        }
    }

    public function deleteSchedule(int $scheduleId): void
    {
        $schedule = BackupSchedule::where('site_id', $this->site->id)->findOrFail($scheduleId);
        $name = $schedule->name;
        $schedule->delete();

        $this->loadSchedules();

        $this->dispatch('notify',
            message: 'Schedule "'.$name.'" deleted',
            type: 'success',
            undo: ['event' => 'restore-schedule', 'params' => ['scheduleId' => $scheduleId]],
        );
    }

    public function restoreSchedule(int $scheduleId): void
    {
        $schedule = BackupSchedule::withTrashed()
            ->where('site_id', $this->site->id)
            ->findOrFail($scheduleId);

        $schedule->restore();

        $this->loadSchedules();

        $this->dispatch('notify',
            message: 'Schedule "'.$schedule->name.'" restored',
            type: 'success',
        );
    }
}
