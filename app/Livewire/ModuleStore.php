<?php

namespace App\Livewire;

use App\Models\Module;
use App\Models\ModuleMarketplace;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;

class ModuleStore extends Component
{
    public string $search = '';

    public string $licenseType = 'all';

    /**
     * @var list<string>
     */
    public array $licenseTypes = ['all', 'free', 'paid', 'freemium', 'open-source'];

    /** @var array<string, array<string, string>> */
    protected $queryString = [
        'search' => ['except' => ''],
        'licenseType' => ['except' => 'all'],
    ];

    public function render(): View
    {
        $packages = $this->query()->orderBy('display_name')->get();

        $installedAliases = Module::query()
            ->where('is_installed', true)
            ->pluck('alias')
            ->all();

        return view('livewire.module-store', [
            'packages' => $packages,
            'installedAliases' => $installedAliases,
            'featured' => ModuleMarketplace::query()->active()->verified()->popular()->take(3)->get(),
            'popular' => ModuleMarketplace::query()->active()->popular()->take(6)->get(),
            'topRated' => ModuleMarketplace::query()->active()->where('rating_count', '>', 0)->topRated()->take(6)->get(),
            'recentlyAdded' => ModuleMarketplace::query()->active()->latest()->take(6)->get(),
            'recentlyUpdated' => ModuleMarketplace::query()->active()->orderByDesc('last_updated')->orderByDesc('updated_at')->take(6)->get(),
            'freeSpotlight' => ModuleMarketplace::query()->active()->free()->popular()->take(6)->get(),
            'verifiedAuthors' => ModuleMarketplace::query()->active()->verified()->distinct()->pluck('author'),
        ]);
    }

    /**
     * @return Builder<ModuleMarketplace>
     */
    protected function query(): Builder
    {
        $query = ModuleMarketplace::query()->active();

        if ($this->search !== '') {
            $query->where(function (Builder $query): void {
                $query->where('display_name', 'like', '%'.$this->search.'%')
                    ->orWhere('description', 'like', '%'.$this->search.'%')
                    ->orWhere('package_name', 'like', '%'.$this->search.'%');
            });
        }

        if (in_array($this->licenseType, $this->licenseTypes, true) && $this->licenseType !== 'all') {
            $query->where('license_type', $this->licenseType);
        }

        return $query;
    }
}
