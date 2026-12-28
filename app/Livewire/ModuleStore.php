<?php

namespace App\Livewire;

use App\Models\Module;
use App\Models\ModuleMarketplace;
use App\Models\StoreSavedFilter;
use App\Models\StoreSearchHistory;
use App\Models\StoreSearchSynonym;
use App\Models\StoreUserPreference;
use App\Services\CompatibilityService;
use App\Services\ModuleConflictService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Component;

class ModuleStore extends Component
{
    public string $search = '';

    public string $licenseType = 'all';

    public string $author = '';

    public string $tag = '';

    public string $category = '';

    public float $minRating = 0.0;

    public bool $installedOnly = false;

    public bool $verifiedOnly = false;

    public bool $freeOnly = false;

    public bool $openSourceOnly = false;

    public bool $paidOnly = false;

    public bool $compatibleOnly = false;

    /** @var array<string, mixed>|null */
    public ?array $compatibilityResult = null;

    public string $compatibilityPackage = '';

    /** @var array{has_conflicts: bool, conflicts: list<array{type: string, message: string}>}|null */
    public ?array $conflictResult = null;

    public string $conflictPackage = '';

    public bool $hostingPackageOnly = false;

    public bool $autoUpdatesOnly = false;

    public bool $autoBackupsOnly = false;

    public bool $stagingOnly = false;

    public string $installMethod = '';

    public string $maintenanceStatus = '';

    public string $integration = '';

    public string $dataLocation = '';

    public int $perPage = 12;

    public int $page = 1;

    public string $phpVersion = '';

    public string $database = '';

    public string $disk = '';

    public string $maxPrice = '';

    public string $memory = '';

    public string $language = '';

    public string $programmingLanguage = '';

    public string $operatingSystem = '';

    public string $architecture = '';

    public string $viewMode = 'grid';

    public string $density = 'comfortable';

    public int $columns = 3;

    public string $sort = 'name';

    /**
     * @var list<string>
     */
    public array $sorts = ['name', 'downloads', 'rating', 'newest', 'updated', 'trending'];

    /**
     * @var list<string>
     */
    public array $licenseTypes = ['all', 'free', 'paid', 'freemium', 'open-source'];

    /** @var array<string, array<string, bool|int|string>> */
    protected $queryString = [
        'search' => ['except' => ''],
        'licenseType' => ['except' => 'all'],
        'author' => ['except' => ''],
        'tag' => ['except' => ''],
        'category' => ['except' => ''],
        'minRating' => ['except' => 0],
        'installedOnly' => ['except' => false],
        'verifiedOnly' => ['except' => false],
        'freeOnly' => ['except' => false],
        'openSourceOnly' => ['except' => false],
        'paidOnly' => ['except' => false],
        'compatibleOnly' => ['except' => false],
        'hostingPackageOnly' => ['except' => false],
        'autoUpdatesOnly' => ['except' => false],
        'autoBackupsOnly' => ['except' => false],
        'stagingOnly' => ['except' => false],
        'installMethod' => ['except' => ''],
        'maintenanceStatus' => ['except' => ''],
        'integration' => ['except' => ''],
        'dataLocation' => ['except' => ''],
        'perPage' => ['except' => 12],
        'page' => ['except' => 1],
        'phpVersion' => ['except' => ''],
        'database' => ['except' => ''],
        'disk' => ['except' => ''],
        'maxPrice' => ['except' => ''],
        'memory' => ['except' => ''],
        'language' => ['except' => ''],
        'programmingLanguage' => ['except' => ''],
        'operatingSystem' => ['except' => ''],
        'architecture' => ['except' => ''],
        'viewMode' => ['except' => 'grid'],
        'density' => ['except' => 'comfortable'],
        'columns' => ['except' => 3],
        'sort' => ['except' => 'name'],
    ];

    public function mount(): void
    {
        if (auth()->user()) {
            $this->perPage = StoreUserPreference::perPageFor((string) auth()->id());
            $this->viewMode = StoreUserPreference::viewModeFor((string) auth()->id());
            $this->density = StoreUserPreference::densityFor((string) auth()->id());
            $this->columns = StoreUserPreference::gridColumnsFor((string) auth()->id());
            $this->sort = StoreUserPreference::sortFor((string) auth()->id());
        }
    }

    public function updated(string $property): void
    {
        if ($property !== 'page') {
            $this->page = 1;
        }

        if ($property === 'perPage' && auth()->user()) {
            StoreUserPreference::rememberPerPage((string) auth()->id(), $this->perPage);
        }

        if ($property === 'viewMode' && auth()->user()) {
            StoreUserPreference::rememberViewMode((string) auth()->id(), $this->viewMode);
        }

        if ($property === 'density' && auth()->user()) {
            StoreUserPreference::rememberDensity((string) auth()->id(), $this->density);
        }

        if ($property === 'columns' && auth()->user()) {
            StoreUserPreference::rememberGridColumns((string) auth()->id(), $this->columns);
        }

        if ($property === 'sort' && auth()->user()) {
            StoreUserPreference::rememberSort((string) auth()->id(), $this->sort);
        }
    }

    public function updatedSearch(string $value): void
    {
        $user = auth()->user();
        $query = trim($value);

        if (! $user || mb_strlen($query) < 3) {
            return;
        }

        $recent = StoreSearchHistory::query()
            ->where('user_id', $user->id)
            ->where('query', $query)
            ->where('created_at', '>', now()->subMinute())
            ->exists();

        if (! $recent) {
            StoreSearchHistory::query()->create(['user_id' => $user->id, 'query' => $query]);
        }
    }

    public string $filterName = '';

    public function saveFilters(): void
    {
        $user = auth()->user();
        $name = trim($this->filterName);

        if (! $user || $name === '') {
            return;
        }

        StoreSavedFilter::query()->create([
            'user_id' => $user->id,
            'name' => $name,
            'filters' => [
                'search' => $this->search,
                'licenseType' => $this->licenseType,
                'author' => $this->author,
                'tag' => $this->tag,
                'category' => $this->category,
                'minRating' => $this->minRating,
                'installedOnly' => $this->installedOnly,
                'compatibleOnly' => $this->compatibleOnly,
                'hostingPackageOnly' => $this->hostingPackageOnly,
                'autoUpdatesOnly' => $this->autoUpdatesOnly,
                'autoBackupsOnly' => $this->autoBackupsOnly,
                'stagingOnly' => $this->stagingOnly,
                'installMethod' => $this->installMethod,
                'maintenanceStatus' => $this->maintenanceStatus,
                'integration' => $this->integration,
                'dataLocation' => $this->dataLocation,
                'perPage' => $this->perPage,
                'phpVersion' => $this->phpVersion,
                'database' => $this->database,
                'disk' => $this->disk,
                'memory' => $this->memory,
                'language' => $this->language,
                'programmingLanguage' => $this->programmingLanguage,
                'operatingSystem' => $this->operatingSystem,
                'architecture' => $this->architecture,
                'viewMode' => $this->viewMode,
                'density' => $this->density,
                'columns' => $this->columns,
                'sort' => $this->sort,
            ],
        ]);

        $this->filterName = '';
    }

    public function applySavedFilter(string $id): void
    {
        $saved = $this->ownedSavedFilter($id);

        if (! $saved) {
            return;
        }

        $filters = $saved->filters;
        $this->search = (string) ($filters['search'] ?? '');
        $this->licenseType = (string) ($filters['licenseType'] ?? 'all');
        $this->author = (string) ($filters['author'] ?? '');
        $this->tag = (string) ($filters['tag'] ?? '');
        $this->category = (string) ($filters['category'] ?? '');
        $this->minRating = (float) ($filters['minRating'] ?? 0);
        $this->installedOnly = (bool) ($filters['installedOnly'] ?? false);
        $this->compatibleOnly = (bool) ($filters['compatibleOnly'] ?? false);
        $this->hostingPackageOnly = (bool) ($filters['hostingPackageOnly'] ?? false);
        $this->autoUpdatesOnly = (bool) ($filters['autoUpdatesOnly'] ?? false);
        $this->autoBackupsOnly = (bool) ($filters['autoBackupsOnly'] ?? false);
        $this->stagingOnly = (bool) ($filters['stagingOnly'] ?? false);
        $this->installMethod = (string) ($filters['installMethod'] ?? '');
        $this->maintenanceStatus = (string) ($filters['maintenanceStatus'] ?? '');
        $this->integration = (string) ($filters['integration'] ?? '');
        $this->dataLocation = (string) ($filters['dataLocation'] ?? '');
        $this->perPage = in_array((int) ($filters['perPage'] ?? 12), [12, 24, 48], true) ? (int) $filters['perPage'] : 12;
        $this->page = 1;
        $this->phpVersion = (string) ($filters['phpVersion'] ?? '');
        $this->database = (string) ($filters['database'] ?? '');
        $this->disk = (string) ($filters['disk'] ?? '');
        $this->memory = (string) ($filters['memory'] ?? '');
        $this->language = (string) ($filters['language'] ?? '');
        $this->programmingLanguage = (string) ($filters['programmingLanguage'] ?? '');
        $this->operatingSystem = (string) ($filters['operatingSystem'] ?? '');
        $this->architecture = (string) ($filters['architecture'] ?? '');
        $this->viewMode = in_array($filters['viewMode'] ?? 'grid', ['grid', 'list'], true) ? $filters['viewMode'] : 'grid';
        $this->density = in_array($filters['density'] ?? 'comfortable', ['comfortable', 'compact'], true) ? $filters['density'] : 'comfortable';
        $this->columns = in_array((int) ($filters['columns'] ?? 3), [2, 3, 4], true) ? (int) $filters['columns'] : 3;
        $this->sort = (string) ($filters['sort'] ?? 'name');
    }

    public function deleteSavedFilter(string $id): void
    {
        $this->ownedSavedFilter($id)?->delete();
    }

    public function resetPreferences(): void
    {
        $this->perPage = 12;
        $this->viewMode = 'grid';
        $this->density = 'comfortable';
        $this->columns = 3;
        $this->sort = 'name';
        $this->page = 1;

        if (auth()->user()) {
            $userId = (string) auth()->id();
            StoreUserPreference::rememberPerPage($userId, $this->perPage);
            StoreUserPreference::rememberViewMode($userId, $this->viewMode);
            StoreUserPreference::rememberDensity($userId, $this->density);
            StoreUserPreference::rememberGridColumns($userId, $this->columns);
            StoreUserPreference::rememberSort($userId, $this->sort);
        }
    }

    public function clearFilter(string $key): void
    {
        match ($key) {
            'search' => $this->search = '',
            'licenseType' => $this->licenseType = 'all',
            'author' => $this->author = '',
            'tag' => $this->tag = '',
            'category' => $this->category = '',
            'minRating' => $this->minRating = 0.0,
            'installedOnly' => $this->installedOnly = false,
            'compatibleOnly' => $this->compatibleOnly = false,
            'hostingPackageOnly' => $this->hostingPackageOnly = false,
            'autoUpdatesOnly' => $this->autoUpdatesOnly = false,
            'autoBackupsOnly' => $this->autoBackupsOnly = false,
            'stagingOnly' => $this->stagingOnly = false,
            'installMethod' => $this->installMethod = '',
            'maintenanceStatus' => $this->maintenanceStatus = '',
            'integration' => $this->integration = '',
            'dataLocation' => $this->dataLocation = '',
            'phpVersion' => $this->phpVersion = '',
            'database' => $this->database = '',
            'disk' => $this->disk = '',
            'memory' => $this->memory = '',
            'language' => $this->language = '',
            'programmingLanguage' => $this->programmingLanguage = '',
            'operatingSystem' => $this->operatingSystem = '',
            'architecture' => $this->architecture = '',
            default => null,
        };
    }

    /**
     * @return list<array{key: string, label: string}>
     */
    protected function activeFilterChips(): array
    {
        $chips = [];

        $add = function (string $key, string $label, bool $active) use (&$chips): void {
            if ($active) {
                $chips[] = ['key' => $key, 'label' => $label];
            }
        };

        $add('search', 'Search: '.$this->search, $this->search !== '');
        $add('licenseType', 'License: '.$this->licenseType, $this->licenseType !== 'all');
        $add('author', 'Author: '.$this->author, $this->author !== '');
        $add('tag', 'Tag: '.$this->tag, $this->tag !== '');
        $add('category', 'Category: '.$this->category, $this->category !== '');
        $add('minRating', 'Rating: '.$this->minRating.'+', $this->minRating > 0);
        $add('installedOnly', 'Installed only', $this->installedOnly);
        $add('compatibleOnly', 'Compatible with this server', $this->compatibleOnly);
        $add('hostingPackageOnly', 'Fits this hosting package', $this->hostingPackageOnly);
        $add('autoUpdatesOnly', 'Auto updates only', $this->autoUpdatesOnly);
        $add('autoBackupsOnly', 'Auto backups only', $this->autoBackupsOnly);
        $add('stagingOnly', 'Staging supported only', $this->stagingOnly);
        $add('installMethod', 'Install: '.$this->installMethod, $this->installMethod !== '');
        $add('maintenanceStatus', 'Maintenance: '.$this->maintenanceStatus, $this->maintenanceStatus !== '');
        $add('integration', 'Integration: '.$this->integration, $this->integration !== '');
        $add('dataLocation', 'Data location: '.$this->dataLocation, $this->dataLocation !== '');
        $add('phpVersion', 'PHP: '.$this->phpVersion, $this->phpVersion !== '');
        $add('database', 'Database: '.$this->database, $this->database !== '');
        $add('disk', 'Disk: '.$this->disk, $this->disk !== '');
        $add('memory', 'Memory: '.$this->memory, $this->memory !== '');
        $add('language', 'Language: '.$this->language, $this->language !== '');
        $add('programmingLanguage', 'Programming language: '.$this->programmingLanguage, $this->programmingLanguage !== '');
        $add('operatingSystem', 'OS: '.$this->operatingSystem, $this->operatingSystem !== '');
        $add('architecture', 'Architecture: '.$this->architecture, $this->architecture !== '');

        return $chips;
    }

    public function resetFilters(): void
    {
        $this->resetPreferences();

        $this->search = '';
        $this->licenseType = 'all';
        $this->author = '';
        $this->tag = '';
        $this->category = '';
        $this->minRating = 0.0;
        $this->installedOnly = false;
        $this->compatibleOnly = false;
        $this->verifiedOnly = false;
        $this->freeOnly = false;
        $this->openSourceOnly = false;
        $this->paidOnly = false;
        $this->hostingPackageOnly = false;
        $this->autoUpdatesOnly = false;
        $this->autoBackupsOnly = false;
        $this->stagingOnly = false;
        $this->installMethod = '';
        $this->maintenanceStatus = '';
        $this->integration = '';
        $this->dataLocation = '';
        $this->phpVersion = '';
        $this->database = '';
        $this->disk = '';
        $this->maxPrice = '';
        $this->memory = '';
        $this->language = '';
        $this->programmingLanguage = '';
        $this->operatingSystem = '';
        $this->architecture = '';
    }

    private function ownedSavedFilter(string $id): ?StoreSavedFilter
    {
        $user = auth()->user();

        return $user ? StoreSavedFilter::query()->where('user_id', $user->id)->find($id) : null;
    }

    public function clearSearchHistory(): void
    {
        $user = auth()->user();

        if ($user) {
            StoreSearchHistory::query()->where('user_id', $user->id)->delete();
        }
    }

    public function render(): View
    {
        $packages = $this->sorted($this->query())->get();

        if ($this->compatibleOnly) {
            $packages = $packages->filter(fn (ModuleMarketplace $item): bool => $this->isCompatibleWithServer($item))->values();
        }

        if ($this->verifiedOnly) {
            $packages = $packages->filter(fn (ModuleMarketplace $item): bool => $item->is_verified)->values();
        }

        if ($this->freeOnly) {
            $packages = $packages->filter(fn (ModuleMarketplace $item): bool => $item->isFree())->values();
        }

        if ($this->openSourceOnly) {
            $packages = $packages->filter(fn (ModuleMarketplace $item): bool => $item->license_type === 'open-source')->values();
        }

        if ($this->paidOnly) {
            $packages = $packages->filter(fn (ModuleMarketplace $item): bool => $item->isPaid())->values();
        }

        if ($this->hostingPackageOnly) {
            $packages = $packages->filter(fn (ModuleMarketplace $item): bool => $this->fitsHostingPackage($item))->values();
        }

        if ($this->autoUpdatesOnly) {
            $packages = $packages->filter(fn (ModuleMarketplace $item): bool => $this->hasAutoUpdates($item))->values();
        }

        if ($this->autoBackupsOnly) {
            $packages = $packages->filter(fn (ModuleMarketplace $item): bool => $this->hasFlag($item, ['auto_backups', 'auto_backup', 'backups']))->values();
        }

        if ($this->stagingOnly) {
            $packages = $packages->filter(fn (ModuleMarketplace $item): bool => $this->hasFlag($item, ['staging', 'staging_support']))->values();
        }

        if ($this->installMethod !== '') {
            $packages = $packages->filter(fn (ModuleMarketplace $item): bool => in_array(strtolower($this->installMethod), $this->installMethodsOf($item), true))->values();
        }

        if ($this->maintenanceStatus !== '') {
            $packages = $packages->filter(fn (ModuleMarketplace $item): bool => in_array(strtolower($this->maintenanceStatus), $this->maintenanceStatusesOf($item), true))->values();
        }

        if ($this->integration !== '') {
            $packages = $packages->filter(fn (ModuleMarketplace $item): bool => in_array(strtolower($this->integration), $this->integrationsOf($item), true))->values();
        }

        if ($this->dataLocation !== '') {
            $packages = $packages->filter(fn (ModuleMarketplace $item): bool => in_array(strtolower($this->dataLocation), $this->dataLocationsOf($item), true))->values();
        }

        if ($this->language !== '') {
            $packages = $packages->filter(fn (ModuleMarketplace $item): bool => in_array(strtolower($this->language), $this->languagesOf($item), true))->values();
        }

        if ($this->programmingLanguage !== '') {
            $packages = $packages->filter(fn (ModuleMarketplace $item): bool => in_array(strtolower($this->programmingLanguage), $this->programmingLanguagesOf($item), true))->values();
        }

        $perPage = in_array($this->perPage, [12, 24, 48], true) ? $this->perPage : 12;
        $total = $packages->count();
        $currentPage = max(1, min($this->page, max(1, (int) ceil($total / $perPage))));
        $packages = new LengthAwarePaginator(
            $packages->slice(($currentPage - 1) * $perPage, $perPage)->values(),
            $total,
            $perPage,
            $currentPage,
            ['path' => request()->url(), 'query' => request()->query()],
        );

        $installedAliases = Module::query()
            ->where('is_installed', true)
            ->pluck('alias')
            ->all();

        return view('livewire.module-store', [
            'packages' => $packages,
            'installedAliases' => $installedAliases,
            'featured' => $this->featuredPackages(),
            'popular' => ModuleMarketplace::query()->active()->popular()->take(6)->get(),
            'topRated' => ModuleMarketplace::query()->active()->where('rating_count', '>', 0)->topRated()->take(6)->get(),
            'recentlyAdded' => ModuleMarketplace::query()->active()->latest()->take(6)->get(),
            'recentlyUpdated' => ModuleMarketplace::query()->active()->orderByDesc('last_updated')->orderByDesc('updated_at')->take(6)->get(),
            'freeSpotlight' => ModuleMarketplace::query()->active()->free()->popular()->take(6)->get(),
            'verifiedAuthors' => ModuleMarketplace::query()->active()->verified()->distinct()->pluck('author'),
            'availableUpdates' => $this->availableUpdates(),
            'authors' => ModuleMarketplace::query()->active()->distinct()->orderBy('author')->pluck('author'),
            'tags' => $this->allTags(),
            'activeFilterChips' => $this->activeFilterChips(),
            'filtersActive' => $this->search !== '' || $this->licenseType !== 'all' || $this->author !== '' || $this->tag !== '' || $this->category !== '' || $this->minRating > 0 || $this->installedOnly || $this->compatibleOnly || $this->hostingPackageOnly || $this->autoUpdatesOnly || $this->autoBackupsOnly || $this->stagingOnly || $this->installMethod !== '' || $this->maintenanceStatus !== '' || $this->integration !== '' || $this->dataLocation !== '' || $this->phpVersion !== '' || $this->database !== '' || $this->disk !== '' || $this->memory !== '' || $this->language !== '' || $this->programmingLanguage !== '' || $this->operatingSystem !== '' || $this->architecture !== '' || $this->sort !== 'name',
            'phpVersions' => $this->compatibilityValues('php'),
            'databases' => $this->compatibilityValues('database'),
            'disks' => $this->compatibilityValuesAny(['disk', 'storage']),
            'memories' => $this->compatibilityValuesAny(['memory', 'ram']),
            'languages' => $this->supportedLanguages(),
            'programmingLanguages' => $this->programmingLanguages(),
            'installMethods' => $this->installMethods(),
            'maintenanceStatuses' => $this->maintenanceStatuses(),
            'integrations' => $this->integrationOptions(),
            'dataLocations' => $this->dataLocationOptions(),
            'operatingSystems' => $this->compatibilityValuesAny(['os', 'operating_system']),
            'architectures' => $this->compatibilityValuesAny(['arch', 'architecture']),
            'categories' => ModuleMarketplace::query()->active()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
            'recentSearches' => auth()->user() ? StoreSearchHistory::recentFor((string) auth()->id()) : [],
            'popularSearches' => StoreSearchHistory::popular(),
            'searchSuggestion' => $packages->isEmpty() && $this->search !== '' ? $this->suggestSearch() : null,
            'savedFilters' => auth()->user() ? StoreSavedFilter::query()->where('user_id', auth()->id())->latest()->get() : collect(),
        ]);
    }

    /**
     * Closest catalog term for a misspelled search, from local data only.
     */
    protected function suggestSearch(): ?string
    {
        $needle = strtolower(trim($this->search));

        if (mb_strlen($needle) < 3) {
            return null;
        }

        $candidates = ModuleMarketplace::query()->active()->get()
            ->flatMap(fn (ModuleMarketplace $item): array => array_merge(
                [$item->display_name, $item->package_name],
                $item->tags ?? [],
            ))
            ->filter(fn ($candidate): bool => $candidate !== '')
            ->unique();

        $best = null;
        $bestDistance = 3;

        foreach ($candidates as $candidate) {
            $distance = levenshtein($needle, strtolower((string) $candidate));

            if ($distance > 0 && $distance < $bestDistance) {
                $bestDistance = $distance;
                $best = (string) $candidate;
            }
        }

        return $best;
    }

    /**
     * Packages marked featured by an admin, most downloaded first. Falls
     * back to verified popular packages when nothing is featured yet.
     *
     * @return Collection<int, ModuleMarketplace>
     */
    protected function featuredPackages(): Collection
    {
        $featured = ModuleMarketplace::query()->active()->featured()->popular()->take(3)->get();

        return $featured->isNotEmpty()
            ? $featured
            : ModuleMarketplace::query()->active()->verified()->popular()->take(3)->get();
    }

    /**
     * Installed modules with a newer version in the catalog. Local panel
     * data only, nothing is sent to the shop.
     *
     * @return list<array{module: Module, package: ModuleMarketplace}>
     */
    protected function availableUpdates(): array
    {
        $installed = Module::query()->where('is_installed', true)->get()->keyBy('alias');

        if ($installed->isEmpty()) {
            return [];
        }

        $updates = [];

        foreach (ModuleMarketplace::query()->active()->whereIn('package_name', $installed->keys())->get() as $package) {
            $module = $installed->get($package->package_name);

            if ($module && $package->version && version_compare($package->version, (string) ($module->version ?? '0.0.0'), '>')) {
                $updates[] = ['module' => $module, 'package' => $package];
            }
        }

        return $updates;
    }

    protected function hasAutoUpdates(ModuleMarketplace $item): bool
    {
        return $this->hasFlag($item, ['auto_updates', 'auto_update']);
    }

    /**
     * @param  list<string>  $keys
     */
    protected function hasFlag(ModuleMarketplace $item, array $keys): bool
    {
        foreach ($keys as $key) {
            $value = $item->compatibility[$key] ?? null;

            if ($value === true || $value === 1 || $value === '1' || (is_string($value) && in_array(strtolower($value), ['true', 'yes'], true))) {
                return true;
            }
        }

        return false;
    }

    protected function fitsHostingPackage(ModuleMarketplace $item): bool
    {
        if (! $this->isCompatibleWithServer($item)) {
            return false;
        }

        $requiredDatabase = $item->compatibility['database'] ?? null;

        if (! is_string($requiredDatabase) || $requiredDatabase === '') {
            return true;
        }

        return strtolower($requiredDatabase) === strtolower((string) config('database.default', ''));
    }

    public function checkCompatibility(string $packageName): void
    {
        $package = ModuleMarketplace::query()->where('package_name', $packageName)->first();

        if (! $package) {
            $this->compatibilityPackage = $packageName;
            $this->compatibilityResult = [
                'compatible' => false,
                'checks' => [
                    'package' => ['ok' => false, 'message' => 'Package not found.'],
                ],
            ];

            return;
        }

        $this->compatibilityPackage = $packageName;
        $this->compatibilityResult = app(CompatibilityService::class)->check($package);
    }

    public function clearCompatibility(): void
    {
        $this->compatibilityResult = null;
        $this->compatibilityPackage = '';
    }

    public function checkConflicts(string $packageName): void
    {
        $package = ModuleMarketplace::query()->where('package_name', $packageName)->first();

        if (! $package) {
            $this->conflictPackage = $packageName;
            $this->conflictResult = [
                'has_conflicts' => true,
                'conflicts' => [['type' => 'package', 'message' => 'Package not found.']],
            ];

            return;
        }

        $this->conflictPackage = $packageName;
        $this->conflictResult = app(ModuleConflictService::class)->check($package);
    }

    public function clearConflicts(): void
    {
        $this->conflictResult = null;
        $this->conflictPackage = '';
    }

    protected function isCompatibleWithServer(ModuleMarketplace $item): bool
    {
        $panelVersion = (string) config('app.version', '2.0.0');

        if (! $item->isCompatible($panelVersion)) {
            return false;
        }

        $requiredPhp = $item->compatibility['php'] ?? null;

        return ! is_string($requiredPhp) || $requiredPhp === '' || version_compare(PHP_VERSION, $requiredPhp, '>=');
    }

    /**
     * Distinct values for one compatibility key from active packages.
     *
     * @return list<string>
     */
    /**
     * Distinct values for any of the given compatibility keys.
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    /**
     * @return list<string>
     */
    /**
     * @return list<string>
     */
    /**
     * @return list<string>
     */
    /**
     * @return list<string>
     */
    /**
     * @return list<string>
     */
    /**
     * @return list<string>
     */
    protected function dataLocationOptions(): array
    {
        $values = ModuleMarketplace::query()
            ->active()
            ->pluck('compatibility')
            ->flatMap(fn ($compatibility): array => $this->dataLocationsOf(new ModuleMarketplace(['compatibility' => $compatibility])))
            ->unique()
            ->sort()
            ->values()
            ->all();

        return array_values($values);
    }

    /**
     * @return list<string>
     */
    protected function dataLocationsOf(ModuleMarketplace $item): array
    {
        $raw = $item->compatibility['data_location'] ?? $item->compatibility['location'] ?? $item->compatibility['region'] ?? $item->compatibility['hosting_location'] ?? [];
        $parts = is_array($raw) ? $raw : explode(',', (string) $raw);

        return array_values(array_filter(array_map(fn ($part): string => strtolower(trim((string) $part)), $parts)));
    }

    /**
     * @return list<string>
     */
    protected function integrationOptions(): array
    {
        $values = ModuleMarketplace::query()
            ->active()
            ->pluck('compatibility')
            ->flatMap(fn ($compatibility): array => $this->integrationsOf(new ModuleMarketplace(['compatibility' => $compatibility])))
            ->unique()
            ->sort()
            ->values()
            ->all();

        return array_values($values);
    }

    /**
     * @return list<string>
     */
    protected function integrationsOf(ModuleMarketplace $item): array
    {
        $raw = $item->compatibility['integrations'] ?? $item->compatibility['integration'] ?? [];
        $parts = is_array($raw) ? $raw : explode(',', (string) $raw);

        return array_values(array_filter(array_map(fn ($part): string => strtolower(trim((string) $part)), $parts)));
    }

    /**
     * @return list<string>
     */
    protected function maintenanceStatuses(): array
    {
        $statuses = ModuleMarketplace::query()
            ->active()
            ->pluck('compatibility')
            ->flatMap(fn ($compatibility): array => $this->maintenanceStatusesOf(new ModuleMarketplace(['compatibility' => $compatibility])))
            ->unique()
            ->sort()
            ->values()
            ->all();

        return array_values($statuses);
    }

    /**
     * @return list<string>
     */
    protected function maintenanceStatusesOf(ModuleMarketplace $item): array
    {
        $raw = $item->compatibility['maintenance_status'] ?? $item->compatibility['maintenance'] ?? $item->compatibility['support_status'] ?? [];
        $parts = is_array($raw) ? $raw : explode(',', (string) $raw);

        return array_values(array_filter(array_map(fn ($part): string => strtolower(trim((string) $part)), $parts)));
    }

    /**
     * @return list<string>
     */
    protected function installMethods(): array
    {
        $methods = ModuleMarketplace::query()
            ->active()
            ->pluck('compatibility')
            ->flatMap(fn ($compatibility): array => $this->installMethodsOf(new ModuleMarketplace(['compatibility' => $compatibility])))
            ->unique()
            ->sort()
            ->values()
            ->all();

        return array_values($methods);
    }

    /**
     * @return list<string>
     */
    protected function installMethodsOf(ModuleMarketplace $item): array
    {
        $raw = $item->compatibility['install_method'] ?? $item->compatibility['installMethod'] ?? $item->compatibility['installation_method'] ?? [];
        $parts = is_array($raw) ? $raw : explode(',', (string) $raw);

        return array_values(array_filter(array_map(fn ($part): string => strtolower(trim((string) $part)), $parts)));
    }

    /**
     * @return list<string>
     */
    protected function programmingLanguages(): array
    {
        $languages = ModuleMarketplace::query()
            ->active()
            ->pluck('compatibility')
            ->flatMap(fn ($compatibility): array => $this->programmingLanguagesOf(new ModuleMarketplace(['compatibility' => $compatibility])))
            ->unique()
            ->sort()
            ->values()
            ->all();

        return array_values($languages);
    }

    /**
     * @return list<string>
     */
    protected function programmingLanguagesOf(ModuleMarketplace $item): array
    {
        $raw = $item->compatibility['programming_language'] ?? $item->compatibility['lang'] ?? [];
        $parts = is_array($raw) ? $raw : explode(',', (string) $raw);

        return array_values(array_filter(array_map(fn ($part): string => strtolower(trim((string) $part)), $parts)));
    }

    /**
     * @return list<string>
     */
    protected function supportedLanguages(): array
    {
        $languages = ModuleMarketplace::query()
            ->active()
            ->pluck('compatibility')
            ->flatMap(fn ($compatibility): array => $this->languagesOf(new ModuleMarketplace(['compatibility' => $compatibility])))
            ->unique()
            ->sort()
            ->values()
            ->all();

        return array_values($languages);
    }

    /**
     * @return list<string>
     */
    protected function languagesOf(ModuleMarketplace $item): array
    {
        $raw = $item->compatibility['languages'] ?? $item->compatibility['language'] ?? [];
        $parts = is_array($raw) ? $raw : explode(',', (string) $raw);

        return array_values(array_filter(array_map(fn ($part): string => strtolower(trim((string) $part)), $parts)));
    }

    /**
     * @param  list<string>  $keys
     * @return list<string>
     */
    protected function compatibilityValuesAny(array $keys): array
    {
        $values = [];

        foreach ($keys as $key) {
            $values = array_merge($values, $this->compatibilityValues($key));
        }

        $values = array_values(array_unique($values));
        sort($values);

        return $values;
    }

    /**
     * @return list<string>
     */
    protected function compatibilityValues(string $key): array
    {
        $values = ModuleMarketplace::query()
            ->active()
            ->whereNotNull('compatibility')
            ->pluck('compatibility')
            ->map(fn ($compatibility): string => is_array($compatibility) ? (string) ($compatibility[$key] ?? '') : '')
            ->filter(fn (string $value): bool => $value !== '')
            ->unique()
            ->sort()
            ->values()
            ->all();

        return array_values($values);
    }

    /**
     * @return Builder<ModuleMarketplace>
     */
    protected function query(): Builder
    {
        $query = ModuleMarketplace::query()->active();

        if ($this->search !== '') {
            $terms = array_values(array_unique(array_merge(
                [$this->search],
                StoreSearchSynonym::forTerm($this->search),
            )));

            $query->where(function (Builder $query) use ($terms): void {
                foreach ($terms as $term) {
                    $query->orWhere('display_name', 'like', '%'.$term.'%')
                        ->orWhere('description', 'like', '%'.$term.'%')
                        ->orWhere('package_name', 'like', '%'.$term.'%')
                        ->orWhere('author', 'like', '%'.$term.'%')
                        ->orWhereJsonContains('tags', strtolower($term))
                        ->orWhere('compatibility', 'like', '%'.$term.'%');
                }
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

        if ($this->category !== '') {
            $query->where('category', $this->category);
        }

        if ($this->minRating > 0) {
            $query->where('rating', '>=', $this->minRating);
        }

        if ($this->phpVersion !== '') {
            $query->where('compatibility', 'like', '%"php":"'.$this->phpVersion.'"%');
        }

        if ($this->database !== '') {
            $query->where('compatibility', 'like', '%"database":"'.$this->database.'"%');
        }

        if ($this->disk !== '') {
            $query->where(fn (Builder $q) => $q->where('compatibility', 'like', '%"disk":"'.$this->disk.'"%')->orWhere('compatibility', 'like', '%"storage":"'.$this->disk.'"%'));
        }

        if ($this->maxPrice !== '' && is_numeric($this->maxPrice)) {
            $query->where('price', '<=', (float) $this->maxPrice);
        }

        if ($this->memory !== '') {
            $query->where(fn (Builder $q) => $q->where('compatibility', 'like', '%"memory":"'.$this->memory.'"%')->orWhere('compatibility', 'like', '%"ram":"'.$this->memory.'"%'));
        }

        if ($this->operatingSystem !== '') {
            $query->where(fn (Builder $q) => $q->where('compatibility', 'like', '%"os":"'.$this->operatingSystem.'"%')->orWhere('compatibility', 'like', '%"operating_system":"'.$this->operatingSystem.'"%'));
        }

        if ($this->architecture !== '') {
            $query->where(fn (Builder $q) => $q->where('compatibility', 'like', '%"arch":"'.$this->architecture.'"%')->orWhere('compatibility', 'like', '%"architecture":"'.$this->architecture.'"%'));
        }

        if ($this->installedOnly) {
            $query->whereIn('package_name', Module::query()->where('is_installed', true)->pluck('alias'));
        }

        return $query;
    }

    /**
     * @return Builder<ModuleMarketplace>
     */
    /**
     * @param  Builder<ModuleMarketplace>  $query
     * @return Builder<ModuleMarketplace>
     */
    protected function sorted(Builder $query): Builder
    {
        return match ($this->sort) {
            'downloads' => $query->orderByDesc('downloads'),
            'rating' => $query->orderByDesc('rating'),
            'trending' => $query->orderByDesc('downloads')->orderByDesc('rating')->orderByDesc('last_updated'),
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
