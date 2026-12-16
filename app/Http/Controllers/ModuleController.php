<?php

namespace App\Http\Controllers;

use App\Models\Module;
use App\Models\ModuleMarketplace;
use App\Services\ModuleRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ModuleController extends Controller
{
    public function __construct(
        private ModuleRegistry $moduleRegistry
    ) {
        $this->middleware(['auth', 'verified']);
    }

    /**
     * Display a listing of the modules.
     */
    public function index(): View
    {
        // Use the Livewire component for the module manager
        return view('modules.manager');
    }

    /**
     * Display the app store with all available packages.
     */
    public function store(): View
    {
        return view('modules.store');
    }

    /**
     * Display one app store package. Public catalog data only, no shop data.
     */
    public function storeShow(string $package): View
    {
        $item = ModuleMarketplace::query()
            ->active()
            ->where(function ($query) use ($package): void {
                $query->where('slug', $package)->orWhere('package_name', $package);
            })
            ->firstOrFail();

        $related = ModuleMarketplace::query()
            ->active()
            ->whereKeyNot($item->getKey())
            ->where('license_type', $item->license_type)
            ->popular()
            ->take(3)
            ->get();

        $installed = Module::query()
            ->where('alias', $item->package_name)
            ->where('is_installed', true)
            ->exists();

        $previous = (string) request()->headers->get('referer', '');
        $storePath = parse_url(route('modules.store'), PHP_URL_PATH);
        $backUrl = $storePath && str_contains($previous, $storePath)
            ? $previous
            : route('modules.store');

        return view('modules.store-show', [
            'package' => $item,
            'related' => $related,
            'installed' => $installed,
            'backUrl' => $backUrl,
        ]);
    }

    /**
     * Display the store admin page for active and featured flags.
     */
    public function storeAdmin(): View
    {
        return view('modules.store-admin');
    }

    /**
     * Compare up to four store packages side by side. Public catalog data only.
     */
    public function storeCompare(Request $request): View
    {
        $raw = $request->query('packages', '');
        $parts = is_array($raw) ? $raw : explode(',', (string) $raw);
        $keys = array_values(array_filter(array_map('trim', $parts)));

        $packages = ModuleMarketplace::query()
            ->active()
            ->where(fn ($query) => $query->whereIn('slug', $keys)->orWhereIn('package_name', $keys))
            ->get()
            ->sortBy(function (ModuleMarketplace $item) use ($keys): int {
                $slugPos = array_search($item->slug, $keys, true);
                $namePos = array_search($item->package_name, $keys, true);

                return min($slugPos === false ? PHP_INT_MAX : $slugPos, $namePos === false ? PHP_INT_MAX : $namePos);
            })
            ->take(4)
            ->values();

        return view('modules.store-compare', ['packages' => $packages]);
    }

    /**
     * Display the specified module.
     */
    public function show(string $id): View
    {
        $module = Module::with(['menuItems', 'permissions'])->findOrFail($id);

        return view('modules.show', [
            'module' => $module,
        ]);
    }

    /**
     * Enable a module.
     */
    public function enable(string $id): RedirectResponse
    {
        $this->authorize('server.configure');
        $module = Module::findOrFail($id);

        try {
            $this->moduleRegistry->enable($module);

            return redirect()
                ->route('modules.index')
                ->with('success', "Module '{$module->name}' has been enabled successfully.");
        } catch (\Exception $e) {
            return redirect()
                ->route('modules.index')
                ->with('error', "Failed to enable module: {$e->getMessage()}");
        }
    }

    /**
     * Disable a module.
     */
    public function disable(string $id): RedirectResponse
    {
        $this->authorize('server.configure');
        $module = Module::findOrFail($id);

        try {
            $this->moduleRegistry->disable($module);

            return redirect()
                ->route('modules.index')
                ->with('success', "Module '{$module->name}' has been disabled successfully.");
        } catch (\Exception $e) {
            return redirect()
                ->route('modules.index')
                ->with('error', "Failed to disable module: {$e->getMessage()}");
        }
    }

    /**
     * Toggle module status (enable/disable).
     */
    public function toggle(string $id): RedirectResponse
    {
        $module = Module::findOrFail($id);

        if ($module->is_active) {
            return $this->disable($id);
        }

        return $this->enable($id);
    }
}
