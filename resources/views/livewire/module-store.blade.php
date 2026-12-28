<div x-data="{ focusSearch() { document.getElementById('store-search')?.focus(); } }" x-on:keydown.window.prevent="if (event.key === '/' && !['INPUT', 'TEXTAREA'].includes(document.activeElement?.tagName)) { focusSearch(); }">
    @if(!empty($activeFilterChips))
        <div class="mt-3 flex flex-wrap items-center gap-2">
            <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ count($activeFilterChips) }} active {{ count($activeFilterChips) === 1 ? 'filter' : 'filters' }}:</span>
            @foreach($activeFilterChips as $chip)
                <span class="inline-flex items-center gap-1 rounded-full bg-purple-100 px-2.5 py-1 text-xs text-purple-800 dark:bg-purple-700/20 dark:text-purple-200">
                    {{ $chip['label'] }}
                    <button type="button" wire:click="clearFilter('{{ $chip['key'] }}')" class="hover:text-red-600" aria-label="Remove filter {{ $chip['label'] }}">×</button>
                </span>
            @endforeach
            <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ $packages->total() }} {{ $packages->total() === 1 ? 'result' : 'results' }}</span>
            <button type="button" wire:click="resetFilters" class="text-xs text-purple-700 hover:underline dark:text-purple-300">Clear all</button>
        </div>
    @endif

    @if(! $filtersActive)
        @if(!empty($availableUpdates))
            <section class="rounded-lg border border-amber-200 bg-amber-50 p-4 dark:border-amber-800 dark:bg-amber-950/40">
                <h3 class="text-base font-semibold text-amber-900 dark:text-amber-200">Updates available</h3>
                <ul class="mt-2 space-y-1 text-sm text-amber-800 dark:text-amber-300">
                    @foreach($availableUpdates as $update)
                        <li>
                            <a href="{{ route('modules.store.show', $update['package']->slug ?? $update['package']->package_name) }}" class="font-medium hover:underline">{{ $update['package']->display_name }}</a>
                            v{{ $update['module']->version ?? '0.0.0' }} → v{{ $update['package']->version }}
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @foreach([
            ['title' => 'Featured apps', 'items' => $featured],
            ['title' => 'Popular apps', 'items' => $popular],
            ['title' => 'Top rated apps', 'items' => $topRated],
            ['title' => 'Recently added', 'items' => $recentlyAdded],
            ['title' => 'Recently updated', 'items' => $recentlyUpdated],
            ['title' => 'Free apps in the spotlight', 'items' => $freeSpotlight],
        ] as $section)
            @if($section['items']->isNotEmpty())
                <section class="mt-8 first:mt-0">
                    <h3 class="text-base font-semibold text-zinc-900 dark:text-white">{{ $section['title'] }}</h3>
                    <div class="mt-3 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        @foreach($section['items'] as $package)
                            @include('livewire.partials.store-package-card', ['package' => $package, 'installedAliases' => $installedAliases])
                        @endforeach
                    </div>
                </section>
            @endif
        @endforeach

        @if($verifiedAuthors->isNotEmpty())
            <section class="mt-8">
                <h3 class="text-base font-semibold text-zinc-900 dark:text-white">Verified developers</h3>
                <div class="mt-3 flex flex-wrap gap-2">
                    @foreach($verifiedAuthors as $author)
                        <span class="rounded-full bg-zinc-100 px-3 py-1 text-sm text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ $author }}</span>
                    @endforeach
                </div>
            </section>
        @endif

        <h3 class="mt-10 text-base font-semibold text-zinc-900 dark:text-white">All apps</h3>
    @endif

    {{-- Filters --}}
    <div class="mt-4 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="relative">
            <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-zinc-400"></i>
            <input id="store-search" aria-label="Search app store" wire:model.live.debounce.300ms="search"
                   class="h-9 w-full rounded-lg border border-zinc-200 bg-white pl-9 pr-3 text-sm outline-none focus:border-purple-700 focus:ring-2 focus:ring-purple-700/20 dark:border-zinc-800 dark:bg-zinc-950 sm:w-64"
                   placeholder="Search the store...">
        </div>
        <div class="flex flex-wrap gap-2">
            <select wire:model.live="licenseType" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                @foreach($licenseTypes as $type)
                    <option value="{{ $type }}">{{ ucfirst($type === 'all' ? 'All licences' : $type) }}</option>
                @endforeach
            </select>
            <select wire:model.live="author" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                <option value="">All authors</option>
                @foreach($authors as $item)
                    <option value="{{ $item }}">{{ $item }}</option>
                @endforeach
            </select>
            <select wire:model.live="tag" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                <option value="">All tags</option>
                @foreach($tags as $item)
                    <option value="{{ $item }}">{{ $item }}</option>
                @endforeach
            </select>
            <select wire:model.live="category" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                <option value="">All categories</option>
                @foreach($categories as $item)
                    <option value="{{ $item }}">{{ ucfirst($item) }}</option>
                @endforeach
            </select>
            <select wire:model.live.number="minRating" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                <option value="0">Any rating</option>
                <option value="3">3 and up</option>
                <option value="4">4 and up</option>
                <option value="4.5">4.5 and up</option>
            </select>
            <label class="flex h-9 items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                <input type="checkbox" wire:model.live="installedOnly" class="h-4 w-4 rounded border-zinc-300 text-purple-700 focus:ring-purple-700">
                Installed only
            </label>
            <label class="flex h-9 items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                <input type="checkbox" wire:model.live="compatibleOnly" class="h-4 w-4 rounded border-zinc-300 text-purple-700 focus:ring-purple-700">
                Compatible with this server
            </label>
            <label class="flex h-9 items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                <input type="checkbox" wire:model.live="verifiedOnly" class="h-4 w-4 rounded border-zinc-300 text-purple-700 focus:ring-purple-700">
                Verified only
            </label>
            <label class="flex h-9 items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                <input type="checkbox" wire:model.live="freeOnly" class="h-4 w-4 rounded border-zinc-300 text-purple-700 focus:ring-purple-700">
                Free only
            </label>
            <label class="flex h-9 items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                <input type="checkbox" wire:model.live="openSourceOnly" class="h-4 w-4 rounded border-zinc-300 text-purple-700 focus:ring-purple-700">
                Open source only
            </label>
            <label class="flex h-9 items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                <input type="checkbox" wire:model.live="paidOnly" class="h-4 w-4 rounded border-zinc-300 text-purple-700 focus:ring-purple-700">
                Paid only
            </label>
            <label class="flex h-9 items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                <input type="checkbox" wire:model.live="hostingPackageOnly" class="h-4 w-4 rounded border-zinc-300 text-purple-700 focus:ring-purple-700">
                Fits this hosting package
            </label>
            <label class="flex h-9 items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                <input type="checkbox" wire:model.live="autoUpdatesOnly" class="h-4 w-4 rounded border-zinc-300 text-purple-700 focus:ring-purple-700">
                Auto updates only
            </label>
            <label class="flex h-9 items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                <input type="checkbox" wire:model.live="autoBackupsOnly" class="h-4 w-4 rounded border-zinc-300 text-purple-700 focus:ring-purple-700">
                Auto backups only
            </label>
            <label class="flex h-9 items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                <input type="checkbox" wire:model.live="stagingOnly" class="h-4 w-4 rounded border-zinc-300 text-purple-700 focus:ring-purple-700">
                Staging supported only
            </label>
            <select wire:model.live="phpVersion" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                <option value="">Any PHP version</option>
                @foreach($phpVersions as $item)
                    <option value="{{ $item }}">PHP {{ $item }}</option>
                @endforeach
            </select>
            <select wire:model.live="database" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                <option value="">Any database</option>
                @foreach($databases as $item)
                    <option value="{{ $item }}">{{ ucfirst($item) }}</option>
                @endforeach
            </select>
            <select wire:model.live="disk" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                <option value="">Any disk space</option>
                @foreach($disks as $item)
                    <option value="{{ $item }}">{{ $item }} disk</option>
                @endforeach
            </select>
            <input type="number" min="0" step="0.01" wire:model.live.debounce.300ms="maxPrice" placeholder="Max price" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
            <select wire:model.live="memory" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                <option value="">Any memory</option>
                @foreach($memories as $item)
                    <option value="{{ $item }}">{{ $item }} memory</option>
                @endforeach
            </select>
            <select wire:model.live="language" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                <option value="">Any language</option>
                @foreach($languages as $item)
                    <option value="{{ $item }}">{{ strtoupper($item) }}</option>
                @endforeach
            </select>
            <select wire:model.live="operatingSystem" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                <option value="">Any operating system</option>
                @foreach($operatingSystems as $item)
                    <option value="{{ $item }}">{{ ucfirst($item) }}</option>
                @endforeach
            </select>
            <select wire:model.live="architecture" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                <option value="">Any architecture</option>
                @foreach($architectures as $item)
                    <option value="{{ $item }}">{{ $item }}</option>
                @endforeach
            </select>
            <select wire:model.live="programmingLanguage" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                <option value="">Any programming language</option>
                @foreach($programmingLanguages as $item)
                    <option value="{{ $item }}">{{ ucfirst($item) }}</option>
                @endforeach
            </select>
            <select wire:model.live="installMethod" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                <option value="">Any install method</option>
                @foreach($installMethods as $item)
                    <option value="{{ $item }}">{{ ucfirst(str_replace('-', ' ', $item)) }}</option>
                @endforeach
            </select>
            <select wire:model.live="maintenanceStatus" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                <option value="">Any maintenance status</option>
                @foreach($maintenanceStatuses as $item)
                    <option value="{{ $item }}">{{ ucfirst(str_replace('-', ' ', $item)) }}</option>
                @endforeach
            </select>
            <select wire:model.live="integration" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                <option value="">Any integration</option>
                @foreach($integrations as $item)
                    <option value="{{ $item }}">{{ ucfirst(str_replace('-', ' ', $item)) }}</option>
                @endforeach
            </select>
            <select wire:model.live="dataLocation" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                <option value="">Any data location</option>
                @foreach($dataLocations as $item)
                    <option value="{{ $item }}">{{ strtoupper($item) }}</option>
                @endforeach
            </select>
            <select wire:model.live="sort" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                @foreach($sorts as $option)
                    <option value="{{ $option }}">{{ ['name' => 'Sort by name', 'downloads' => 'Sort by downloads', 'rating' => 'Sort by rating', 'newest' => 'Sort by newest', 'updated' => 'Sort by recently updated', 'trending' => 'Sort by trending'][$option] }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="mt-3 flex flex-wrap items-center gap-2">
        <input type="text" wire:model="filterName" placeholder="Name for current filters" class="h-9 w-56 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
        <button type="button" wire:click="saveFilters" class="rounded-lg border border-purple-300 px-3 py-2 text-sm font-medium text-purple-800 hover:bg-purple-100 dark:text-purple-200">Save filters</button>
        @if($filtersActive)
            <button type="button" wire:click="resetFilters" class="text-sm text-purple-700 hover:underline dark:text-purple-300">Reset filters</button>
        @endif
        @foreach($savedFilters as $saved)
            <span class="inline-flex items-center gap-1 rounded-full bg-purple-100 px-2.5 py-1 text-xs text-purple-800 dark:bg-purple-700/20 dark:text-purple-200">
                <button type="button" wire:click="applySavedFilter('{{ $saved->id }}')" class="hover:underline">{{ $saved->name }}</button>
                <button type="button" wire:click="deleteSavedFilter('{{ $saved->id }}')" class="hover:text-red-600" aria-label="Delete saved filter {{ $saved->name }}">×</button>
            </span>
        @endforeach
    </div>

    @if($search === '' && !empty($popularSearches))
        <div class="mt-3 flex flex-wrap items-center gap-2">
            <span class="text-xs text-zinc-500 dark:text-zinc-400">Popular searches:</span>
            @foreach($popularSearches as $popular)
                <button type="button" wire:click="$set('search', '{{ $popular['query'] }}')" class="rounded-full bg-zinc-100 px-2.5 py-1 text-xs text-zinc-700 hover:bg-zinc-200 dark:bg-zinc-800 dark:text-zinc-300">{{ $popular['query'] }} ({{ $popular['searches'] }})</button>
            @endforeach
        </div>
    @endif

    @if($search === '' && !empty($recentSearches))
        <div class="mt-3 flex flex-wrap items-center gap-2">
            <span class="text-xs text-zinc-500 dark:text-zinc-400">Recent searches:</span>
            @foreach($recentSearches as $recent)
                <button type="button" wire:click="$set('search', '{{ $recent }}')" class="rounded-full bg-zinc-100 px-2.5 py-1 text-xs text-zinc-700 hover:bg-zinc-200 dark:bg-zinc-800 dark:text-zinc-300">{{ $recent }}</button>
            @endforeach
            <button type="button" wire:click="clearSearchHistory" class="text-xs text-purple-700 hover:underline dark:text-purple-300">Clear history</button>
        </div>
    @endif

    {{-- Packages --}}
    @if($packages->isEmpty())
        <div class="mt-8 rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700">
            <p>No packages match your search.</p>
            @if(!empty($searchSuggestion))
                <p class="mt-2">Did you mean
                    <button type="button" wire:click="$set('search', '{{ $searchSuggestion }}')" class="font-medium text-purple-700 hover:underline dark:text-purple-300">{{ $searchSuggestion }}</button>?
                </p>
            @endif
        </div>
    @else
        <section class="mb-3 flex flex-wrap items-center gap-2 rounded-lg border border-zinc-200 bg-white p-3 dark:border-zinc-800 dark:bg-zinc-900">
            <span class="mr-auto text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">View preferences</span>
            <label class="text-xs text-zinc-500 dark:text-zinc-400">Per page
                <select wire:model.live="perPage" class="ml-1 h-8 rounded-lg border border-zinc-200 bg-white px-2 text-xs outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                    @foreach([12, 24, 48] as $size)
                        <option value="{{ $size }}">{{ $size }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-xs text-zinc-500 dark:text-zinc-400">Columns
                <select wire:model.live="columns" class="ml-1 h-8 rounded-lg border border-zinc-200 bg-white px-2 text-xs outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                    @foreach([2, 3, 4] as $size)
                        <option value="{{ $size }}">{{ $size }}</option>
                    @endforeach
                </select>
            </label>
            <button type="button" wire:click="$set('viewMode', 'grid')" class="rounded-lg px-3 py-1.5 text-xs font-medium {{ $viewMode === 'grid' ? 'bg-purple-700 text-white' : 'border border-zinc-300 text-zinc-700 dark:text-zinc-300' }}">Grid</button>
            <button type="button" wire:click="$set('viewMode', 'list')" class="rounded-lg px-3 py-1.5 text-xs font-medium {{ $viewMode === 'list' ? 'bg-purple-700 text-white' : 'border border-zinc-300 text-zinc-700 dark:text-zinc-300' }}">List</button>
            <button type="button" wire:click="$set('density', 'comfortable')" class="rounded-lg px-3 py-1.5 text-xs font-medium {{ $density === 'comfortable' ? 'bg-purple-700 text-white' : 'border border-zinc-300 text-zinc-700 dark:text-zinc-300' }}">Comfortable</button>
            <button type="button" wire:click="$set('density', 'compact')" class="rounded-lg px-3 py-1.5 text-xs font-medium {{ $density === 'compact' ? 'bg-purple-700 text-white' : 'border border-zinc-300 text-zinc-700 dark:text-zinc-300' }}">Compact</button>
            @if(count($activeFilterChips) > 0)
                <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ count($activeFilterChips) }} active {{ count($activeFilterChips) === 1 ? 'filter' : 'filters' }}</span>
            @endif
            <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ $packages->total() }} {{ $packages->total() === 1 ? 'result' : 'results' }}</span>
            <button type="button" wire:click="resetPreferences" class="text-xs text-purple-700 hover:underline dark:text-purple-300">Reset view preferences</button>
        </section>
        @php $gridColumnsClass = [2 => 'xl:grid-cols-2', 3 => 'xl:grid-cols-3', 4 => 'xl:grid-cols-4'][$columns] ?? 'xl:grid-cols-3'; @endphp
        <div class="{{ $viewMode === 'list' ? ($density === 'compact' ? 'space-y-2' : 'space-y-4') : 'grid '.($density === 'compact' ? 'gap-2' : 'gap-4').' md:grid-cols-2 '.$gridColumnsClass }}">
            @foreach($packages as $package)
                @include('livewire.partials.store-package-card', ['package' => $package, 'installedAliases' => $installedAliases])
            @endforeach
        </div>
        @if($packages->hasPages())
            <div class="mt-6">{{ $packages->links() }}</div>
        @endif
    @endif
</div>
