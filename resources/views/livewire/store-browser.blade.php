<div>
    <div class="mb-4 flex flex-wrap gap-3">
        <input type="text" wire:model.live="search" placeholder="Search packages..." class="h-9 flex-1 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950" />
        <select wire:model.live="category" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
            <option value="">All categories</option>
            @foreach(collect($packages)->pluck('category')->unique()->sort()->values() as $cat)
                <option value="{{ $cat }}">{{ $cat }}</option>
            @endforeach
        </select>
        <select wire:model.live="author" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
            <option value="">All authors</option>
            @foreach(collect($packages)->pluck('author_name')->filter()->unique()->sort()->values() as $author)
                <option value="{{ $author }}">{{ $author }}</option>
            @endforeach
        </select>
        <select wire:model.live="sortBy" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
            <option value="name_asc">Name A-Z</option>
            <option value="name_desc">Name Z-A</option>
            <option value="newest">Newest first</option>
            <option value="oldest">Oldest first</option>
        </select>
    </div>

    @if($offline)
        <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-900/20 dark:text-amber-200">
            Store is offline. Showing cached catalog.
        </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @foreach($this->filteredPackages as $package)
            <div class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
                <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $package['display_name'] ?? $package['key'] }}</h3>
                <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-400">{{ $package['summary'] ?? '' }}</p>
                <div class="mt-2 flex items-center gap-2 text-xs text-zinc-500">
                    <span>{{ $package['category'] ?? 'Uncategorized' }}</span>
                    @if(isset($package['version']))
                        <span>v{{ $package['version'] }}</span>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    @if(empty($this->filteredPackages))
        <p class="text-sm text-zinc-500">No packages match your search.</p>
    @endif
</div>
