<div>
    @if(! $filtersActive)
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
            <input wire:model.live.debounce.300ms="search"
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
            <select wire:model.live.number="minRating" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                <option value="0">Any rating</option>
                <option value="3">3 and up</option>
                <option value="4">4 and up</option>
                <option value="4.5">4.5 and up</option>
            </select>
            <select wire:model.live="sort" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                @foreach($sorts as $option)
                    <option value="{{ $option }}">{{ ['name' => 'Sort by name', 'downloads' => 'Sort by downloads', 'rating' => 'Sort by rating', 'newest' => 'Sort by newest', 'updated' => 'Sort by recently updated'][$option] }}</option>
                @endforeach
            </select>
        </div>
    </div>

    {{-- Packages --}}
    @if($packages->isEmpty())
        <p class="mt-8 rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700">
            No packages match your search.
        </p>
    @else
        <div class="mt-6 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach($packages as $package)
                @include('livewire.partials.store-package-card', ['package' => $package, 'installedAliases' => $installedAliases])
            @endforeach
        </div>
    @endif
</div>
