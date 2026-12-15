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

    public string $author = '';

    public string $tag = '';

    public float $minRating = 0.0;

    public string $sort = 'name';

    /**
     * @var list<string>
     */
    public array $sorts = ['name', 'downloads', 'rating', 'newest', 'updated'];

    /**
     * @var list<string>
     */
    public array $licenseTypes = ['all', 'free', 'paid', 'freemium', 'open-source'];

    /** @var array<string, array<string, int|string>> */
    protected $queryString = [
        'search' => ['except' => ''],
        'licenseType' => ['except' => 'all'],
        'author' => ['except' => ''],
        'tag' => ['except' => ''],
        'minRating' => ['except' => 0],
        'sort' => ['except' => 'name'],
    ];

    public function render(): View
    {
        $packages = $this->sorted($this->query())->get();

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
            'authors' => ModuleMarketplace::query()->active()->distinct()->orderBy('author')->pluck('author'),
            'tags' => $this->allTags(),
            'filtersActive' => $this->search !== '' || $this->licenseType !== 'all' || $this->author !== '' || $this->tag !== '' || $this->minRating > 0 || $this->sort !== 'name',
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

        if ($this->author !== '') {
            $query->where('author', $this->author);
        }

        if ($this->tag !== '') {
            $query->whereJsonContains('tags', $this->tag);
        }

        if ($this->minRating > 0) {
            $query->where('rating', '>=', $this->minRating);
        }

        return $query;
    }

    /**
     * @return Builder<ModuleMarketplace>
     */
    protected function sorted(Builder $query): Builder
    {
        return match ($this->sort) {
            'downloads' => $query->orderByDesc('downloads'),
            'rating' => $query->orderByDesc('rating'),
            'newest' => $query->latest(),
            'updated' => $query->orderByDesc('last_updated')->orderByDesc('updated_at'),
            default => $query->orderBy('display_name'),
        };
    }

    /**
     * @return list<string>
     */
    protected function allTags(): array
    {
        $tags = ModuleMarketplace::query()
            ->active()
            ->pluck('tags')
            ->flatten()
            ->filter(fn ($tag): bool => is_string($tag) && $tag !== '')
            ->unique()
            ->sort()
            ->values()
            ->all();

        return array_values($tags);
    }
}
