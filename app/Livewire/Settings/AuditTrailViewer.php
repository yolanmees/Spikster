<?php

namespace App\Livewire\Settings;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogQueryService;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class AuditTrailViewer extends Component
{
    use WithPagination;

    public string $search = '';

    public string $eventType = '';

    public string $severity = '';

    public string $userId = '';

    public string $dateFrom = '';

    public string $dateTo = '';

    /** @var array<int, string> */
    protected $queryString = ['search', 'eventType', 'severity', 'userId', 'dateFrom', 'dateTo'];

    public function render(): View
    {
        $logs = app(AuditLogQueryService::class)->query([
            'search' => $this->search,
            'eventType' => $this->eventType,
            'severity' => $this->severity,
            'userId' => $this->userId,
            'dateFrom' => $this->dateFrom,
            'dateTo' => $this->dateTo,
        ]);

        return view('livewire.settings.audit-trail-viewer', [
            'logs' => $logs->paginate(50),
            'users' => User::orderBy('name')->get(),
            'eventTypes' => AuditLog::select('event_type')->distinct()->pluck('event_type'),
            'severities' => ['info', 'warning', 'critical'],
        ]);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset(['search', 'eventType', 'severity', 'userId', 'dateFrom', 'dateTo']);
    }
}
