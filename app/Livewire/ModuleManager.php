<?php

namespace App\Livewire;

use App\Models\Module;
use App\Services\ModuleRegistry;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Component;
use Livewire\WithPagination;

class ModuleManager extends Component
{
    use WithPagination;

    public string $search = '';

    public string $category = '';

    public string $statusFilter = 'all'; // all, active, inactive

    public mixed $showingModule = null;

    public mixed $moduleDetails = null;

    /** @var array<int, string> Module ids picked for bulk actions. */
    /** @var array<int, string> */
    public array $selected = [];

    /** @var array<string, array<string, string>> */
    protected array $queryString = [
        'search' => ['except' => ''],
        'category' => ['except' => ''],
        'statusFilter' => ['except' => 'all'],
    ];

    public function mount(): void
    {
        //
    }

    public function updatingSearch(mixed $property): void
    {
        $this->resetPage();
    }

    public function updatingCategory(mixed $value): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(mixed $value): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, Module>
     */
    public function getModulesProperty(): LengthAwarePaginator
    {
        $query = Module::query()
            ->with(['dependencies', 'menuItems', 'widgets', 'hooks'])
            ->ordered();

        if ($this->search) {
            $query->where(function ($q) {
                $q->where('name', 'like', "%{$this->search}%")
                    ->orWhere('alias', 'like', "%{$this->search}%")
                    ->orWhere('description', 'like', "%{$this->search}%");
            });
        }

        if ($this->category) {
            $query->byCategory($this->category);
        }

        if ($this->statusFilter === 'active') {
            $query->active();
        } elseif ($this->statusFilter === 'inactive') {
            $query->where('is_active', false);
        }

        return $query->paginate(12);
    }

    /**
     * @return Collection<int, string>
     */
    public function getCategoriesProperty(): Collection
    {
        return Module::query()
            ->select('category')
            ->distinct()
            ->whereNotNull('category')
            ->pluck('category')
            ->sort();
    }

    public function showDetails(int|string $moduleId): void
    {
        $this->showingModule = $moduleId;
        $this->moduleDetails = Module::with([
            'settings',
            'dependencies.requiredModule',
            'dependents.module',
            'menuItems.children',
            'widgets',
            'hooks',
            'permissions.permission',
            'installedBy',
        ])->find($moduleId);
    }

    public function closeDetails(): void
    {
        $this->showingModule = null;
        $this->moduleDetails = null;
    }

    /**
     * List modules found on disk that are not in the database yet.
     *
     * @return list<array<string, mixed>>
     */
    public function getDiscoveredProperty(): array
    {
        $registered = Module::query()->pluck('alias')->all();
        $rows = [];

        foreach (app(ModuleRegistry::class)->discover() as $item) {
            $alias = (string) ($item['alias'] ?? '');

            if ($alias !== '' && ! in_array($alias, $registered, true)) {
                $rows[] = [
                    'alias' => $alias,
                    'name' => (string) ($item['name'] ?? $alias),
                    'description' => (string) ($item['description'] ?? ''),
                ];
            }
        }

        return $rows;
    }

    /** Register a discovered module so it can be enabled from the panel. */
    public function installModule(string $alias): void
    {
        if (! preg_match('/^[A-Za-z0-9_-]{1,64}$/', $alias)) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => 'Invalid module alias',
            ]);

            return;
        }

        try {
            $module = app(ModuleRegistry::class)->register($alias);
            $this->dispatch('notify', [
                'type' => 'success',
                'message' => "{$module->name} installed successfully",
            ]);
        } catch (\Exception $e) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => $e->getMessage(),
            ]);
        }
    }

    public function toggleModule(int|string $moduleId): void
    {
        $module = Module::find($moduleId);

        if (! $module) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => 'Module not found',
            ]);

            return;
        }

        try {
            $registry = app(ModuleRegistry::class);

            if ($module->is_active) {
                $registry->disable($module);
                $this->dispatch('notify', [
                    'type' => 'success',
                    'message' => "{$module->name} disabled successfully",
                ]);
            } else {
                $registry->enable($module);
                $this->dispatch('notify', [
                    'type' => 'success',
                    'message' => "{$module->name} enabled successfully",
                ]);
            }

            // Refresh module details if showing
            if ($this->showingModule == $moduleId) {
                $this->showDetails($moduleId);
            }
        } catch (\Exception $e) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => $e->getMessage(),
            ]);
        }
    }

    public function bulkHealthCheck(): void
    {
        $this->authorize('server.configure');

        if (empty($this->selected)) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => 'Select at least one module first',
            ]);

            return;
        }

        $registry = app(ModuleRegistry::class);
        $healthy = 0;
        $notHealthy = 0;

        foreach (Module::query()->whereIn('id', $this->selected)->get() as $module) {
            try {
                $health = $registry->checkHealth($module);
                if (($health['status'] ?? '') === 'healthy') {
                    $healthy++;
                } else {
                    $notHealthy++;
                }
            } catch (\Exception) {
                $notHealthy++;
            }
        }

        $this->dispatch('notify', [
            'type' => $notHealthy === 0 ? 'success' : 'warning',
            'message' => "Health check complete: {$healthy} healthy, {$notHealthy} not healthy",
        ]);
    }

    public function bulkEnable(): void
    {
        $this->bulkApply(true);
    }

    public function bulkDisable(): void
    {
        $this->bulkApply(false);
    }

    private function bulkApply(bool $enable): void
    {
        $this->authorize('server.configure');

        if (empty($this->selected)) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => 'Select at least one module first',
            ]);

            return;
        }

        $registry = app(ModuleRegistry::class);
        $done = 0;
        $failed = 0;

        foreach (Module::query()->whereIn('id', $this->selected)->get() as $module) {
            try {
                if ($enable) {
                    $registry->enable($module);
                } else {
                    $registry->disable($module);
                }
                $done++;
            } catch (\Exception) {
                $failed++;
            }
        }

        $this->selected = [];
        $verb = $enable ? 'enabled' : 'disabled';
        $message = $failed === 0
            ? "{$done} module(s) {$verb} successfully"
            : "{$done} module(s) {$verb}, {$failed} failed";

        $this->dispatch('notify', [
            'type' => $failed === 0 ? 'success' : 'warning',
            'message' => $message,
        ]);
    }

    public function checkHealth(int|string $moduleId): void
    {
        $module = Module::find($moduleId);

        if (! $module) {
            return;
        }

        try {
            $registry = app(ModuleRegistry::class);
            $health = $registry->checkHealth($module);

            $this->dispatch('notify', [
                'type' => $health['status'] === 'healthy' ? 'success' : 'warning',
                'message' => "Health check complete: {$health['status']}",
            ]);

            // Refresh module details if showing
            if ($this->showingModule == $moduleId) {
                $this->showDetails($moduleId);
            }
        } catch (\Exception $e) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => 'Health check failed: '.$e->getMessage(),
            ]);
        }
    }

    public function render(): View
    {
        return view('livewire.module-manager', [
            'modules' => $this->getModulesProperty(),
            'categories' => $this->getCategoriesProperty(),
        ]);
    }
}
