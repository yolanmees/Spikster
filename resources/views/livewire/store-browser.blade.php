<div>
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
        <select wire:model.live="minRating" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
            <option value="0">Any rating</option>
            <option value="1">1+ stars</option>
            <option value="2">2+ stars</option>
            <option value="3">3+ stars</option>
            <option value="4">4+ stars</option>
            <option value="5">5 stars</option>
        </select>
        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" wire:model.live="verifiedOnly" />
            Verified only
        </label>
        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" wire:model.live="freeOnly" />
            Free only
        </label>
        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" wire:model.live="openSourceOnly" />
            Open source only
        </label>
        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" wire:model.live="paidOnly" />
            Paid only
        </label>
        <label class="flex items-center gap-2 text-sm">
            Max price
            <input type="number" min="0" step="0.01" wire:model.live="maxPrice" class="h-9 w-24 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950" />
        </label>
        <label class="flex items-center gap-2 text-sm">
            Min price
            <input type="number" min="0" step="0.01" wire:model.live="minPrice" class="h-9 w-24 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950" />
        </label>
        <select wire:model.live="tag" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
            <option value="all">All tags</option>
        </select>
        <select wire:model.live="license" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
            <option value="all">All licenses</option>
            @foreach(collect($packages)->pluck('license')->filter()->unique()->sort()->values() as $lic)
                <option value="{{ $lic }}">{{ $lic }}</option>
            @endforeach
        </select>
        <select wire:model.live="sortBy" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
            <option value="name_asc">Name A-Z</option>
            <option value="name_desc">Name Z-A</option>
            <option value="newest">Newest first</option>
            <option value="oldest">Oldest first</option>
            <option value="rating_desc">Rating high to low</option>
            <option value="rating_asc">Rating low to high</option>
            <option value="price_desc">Price high to low</option>
            <option value="price_asc">Price low to high</option>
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

@if($detail)
    <div class="mt-6 rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
        <div class="flex items-center justify-between">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $detail['display_name'] ?? $detail['key'] ?? '' }}</h3>
            <button wire:click="closeDetail" class="text-xs text-zinc-500 hover:text-zinc-700">Close</button>
        </div>

        @if(!empty($detail['dependencies']))
            <div class="mt-3">
                <h4 class="text-xs font-semibold text-zinc-700 dark:text-zinc-300">Dependencies</h4>
                <ul class="mt-1 list-disc pl-5 text-xs text-zinc-600 dark:text-zinc-400">
                    @foreach($detail['dependencies'] as $dep)
                        <li>{{ is_array($dep) ? ($dep['name'] ?? $dep['key'] ?? json_encode($dep)) : $dep }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if(!empty($detail['conflicts']))
            <div class="mt-3">
                <h4 class="text-xs font-semibold text-zinc-700 dark:text-zinc-300">Conflicts</h4>
                <ul class="mt-1 list-disc pl-5 text-xs text-zinc-600 dark:text-zinc-400">
                    @foreach($detail['conflicts'] as $conf)
                        <li>{{ is_array($conf) ? ($conf['name'] ?? $conf['key'] ?? json_encode($conf)) : $conf }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @php
            $screenshots = collect($detail['screenshots'] ?? [])
                ->filter(function ($shot) {
                    $url = is_array($shot) ? ($shot['url'] ?? $shot['src'] ?? '') : $shot;
                    return is_string($url) && str_starts_with($url, 'https://');
                })
                ->values();
        @endphp
        @if($screenshots->isNotEmpty())
            <div class="mt-3">
                <h4 class="text-xs font-semibold text-zinc-700 dark:text-zinc-300">Screenshots</h4>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach($screenshots as $shot)
                        @php
                            $url = is_array($shot) ? ($shot['url'] ?? $shot['src'] ?? '') : $shot;
                            $alt = is_array($shot) ? ($shot['alt'] ?? ($detail['display_name'] ?? $detail['key'] ?? '')) : ($detail['display_name'] ?? $detail['key'] ?? '');
                        @endphp
                        <img src="{{ $url }}" alt="{{ $alt }}" class="h-24 w-auto rounded border border-zinc-200 dark:border-zinc-800" />
                    @endforeach
                </div>
            </div>
        @else
            <p class="mt-3 text-xs text-zinc-500">No screenshots available.</p>
        @endif

        @if(!empty($detail['license']) || !empty($detail['author_name']) || !empty($detail['author']))
            <div class="mt-3 text-xs text-zinc-600 dark:text-zinc-400">
                @if(!empty($detail['license']))
                    <p>License: {{ $detail['license'] }}</p>
                @endif
                @if(!empty($detail['author_name']) || !empty($detail['author']))
                    <p>Author: {{ $detail['author_name'] ?? $detail['author'] }}</p>
                @endif
            </div>
        @else
            <p class="mt-3 text-xs text-zinc-500">No license or author info.</p>
        @endif

        @php
            $docUrl = $detail['documentation_url'] ?? null;
            $srcUrl = $detail['source_url'] ?? null;
        @endphp
        @if($docUrl || $srcUrl)
            <div class="mt-3 text-xs">
                @if($docUrl && str_starts_with($docUrl, 'https://'))
                    <a href="{{ $docUrl }}" target="_blank" rel="noopener" class="text-purple-700 hover:underline">Documentation</a>
                @elseif($docUrl)
                    <span class="text-zinc-500">Documentation: {{ $docUrl }}</span>
                @endif
                @if($srcUrl && str_starts_with($srcUrl, 'https://'))
                    <a href="{{ $srcUrl }}" target="_blank" rel="noopener" class="ml-3 text-purple-700 hover:underline">Source</a>
                @elseif($srcUrl)
                    <span class="ml-3 text-zinc-500">Source: {{ $srcUrl }}</span>
                @endif
            </div>
        @else
            <p class="mt-3 text-xs text-zinc-500">No links available.</p>
        @endif

        @if(!empty($detail['versions']))
            <div class="mt-3">
                <h4 class="text-xs font-semibold text-zinc-700 dark:text-zinc-300">Version history</h4>
                <ul class="mt-1 space-y-1 text-xs text-zinc-600 dark:text-zinc-400">
                    @foreach(collect($detail['versions'])->sortByDesc('published_at')->values() as $ver)
                        <li>
                            <span class="font-medium">{{ $ver['version'] ?? '' }}</span>
                            @if(($ver['version'] ?? '') === ($detail['version'] ?? ''))
                                <span class="ml-1 rounded bg-purple-100 px-1 text-[0.6rem] text-purple-700">current</span>
                            @endif
                            @if(!empty($ver['published_at']))
                                <span class="ml-2 text-zinc-400">{{ $ver['published_at'] }}</span>
                            @endif
                            @php
                                $notes = $ver['notes'] ?? $ver['changelog'] ?? $ver['release_notes'] ?? null;
                            @endphp
                            @if(!empty($notes))
                                <p class="mt-1 text-zinc-500">{{ is_array($notes) ? implode(' ', $notes) : $notes }}</p>
                            @else
                                <p class="mt-1 text-zinc-400 italic">No release notes.</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @else
            <p class="mt-3 text-xs text-zinc-500">No version history available.</p>
        @endif
    </div>
@endif

@if(!empty($this->comparisonPackages))
    <div class="mt-6 rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
        <div class="flex items-center justify-between">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Comparison</h3>
            <button wire:click="clearCompare" class="text-xs text-zinc-500 hover:text-zinc-700">Clear</button>
        </div>
        <div class="mt-3 overflow-x-auto">
            <table class="w-full text-xs text-zinc-700 dark:text-zinc-300">
                <thead>
                    <tr>
                        <th class="p-2 text-left">Field</th>
                        @foreach($this->comparisonPackages as $pkg)
                            <th class="p-2 text-left">{{ $pkg['display_name'] ?? $pkg['key'] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    <tr><td class="p-2 font-medium">Summary</td>@foreach($this->comparisonPackages as $pkg)<td class="p-2">{{ $pkg['summary'] ?? '' }}</td>@endforeach</tr>
                    <tr><td class="p-2 font-medium">Category</td>@foreach($this->comparisonPackages as $pkg)<td class="p-2">{{ $pkg['category'] ?? '' }}</td>@endforeach</tr>
                    <tr><td class="p-2 font-medium">Author</td>@foreach($this->comparisonPackages as $pkg)<td class="p-2">{{ $pkg['author_name'] ?? $pkg['author'] ?? '' }}</td>@endforeach</tr>
                    <tr><td class="p-2 font-medium">License</td>@foreach($this->comparisonPackages as $pkg)<td class="p-2">{{ $pkg['license'] ?? '' }}</td>@endforeach</tr>
                    <tr><td class="p-2 font-medium">Version</td>@foreach($this->comparisonPackages as $pkg)<td class="p-2">{{ $pkg['version'] ?? '' }}</td>@endforeach</tr>
                    <tr><td class="p-2 font-medium">Min panel version</td>@foreach($this->comparisonPackages as $pkg)<td class="p-2">{{ $pkg['min_panel_version'] ?? '' }}</td>@endforeach</tr>
                </tbody>
            </table>
        </div>
    </div>
@else
    <p class="mt-6 text-xs text-zinc-500">No packages selected for comparison.</p>
@endif

</div>
@if($pendingInstall)
    @php
        $pendingPkg = null;
        foreach ($packages as $p) {
            if (($p['key'] ?? '') === $pendingInstall['key']) {
                $pendingPkg = $p;
                break;
            }
        }
        $pendingCompatible = $this->isCompatible(['min_panel_version' => $pendingInstall['minPanelVersion'], 'max_panel_version' => $pendingInstall['maxPanelVersion']]);
    @endphp
    <div class="mt-6 rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
        <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Confirm {{ $pendingInstall['isUpdate'] ? 'update' : 'install' }}</h3>
        <div class="mt-2 text-xs text-zinc-600 dark:text-zinc-400">
            <p>Name: {{ $pendingPkg['display_name'] ?? $pendingInstall['key'] }}</p>
            <p>Version: {{ $pendingInstall['version'] }}</p>
            <p>Category: {{ $pendingPkg['category'] ?? '' }}</p>
            <p>License: {{ $pendingPkg['license'] ?? '' }}</p>
            <p>Compatible: {{ $pendingCompatible ? 'Yes' : 'No' }}</p>
        </div>
        <div class="mt-4 flex gap-2">
            <button wire:click="confirmInstall" class="rounded bg-purple-700 px-3 py-1 text-xs text-white">Confirm</button>
            <button wire:click="cancelInstall" class="rounded border border-zinc-300 px-3 py-1 text-xs">Cancel</button>
        </div>
    </div>
@endif
