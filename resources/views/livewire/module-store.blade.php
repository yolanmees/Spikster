<div>
    {{-- Filters --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="relative">
            <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-zinc-400"></i>
            <input wire:model.live.debounce.300ms="search"
                   class="h-9 w-full rounded-lg border border-zinc-200 bg-white pl-9 pr-3 text-sm outline-none focus:border-purple-700 focus:ring-2 focus:ring-purple-700/20 dark:border-zinc-800 dark:bg-zinc-950 sm:w-64"
                   placeholder="Search the store...">
        </div>
        <select wire:model.live="licenseType"
                class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 focus:ring-2 focus:ring-purple-700/20 dark:border-zinc-800 dark:bg-zinc-950">
            @foreach($licenseTypes as $type)
                <option value="{{ $type }}">{{ ucfirst($type === 'all' ? 'All licences' : $type) }}</option>
            @endforeach
        </select>
    </div>

    {{-- Packages --}}
    @if($packages->isEmpty())
        <p class="mt-8 rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700">
            No packages match your search.
        </p>
    @else
        <div class="mt-6 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach($packages as $package)
                <article class="rounded-lg border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $package->display_name }}</h3>
                            <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">{{ $package->package_name }} · v{{ $package->version }}</p>
                        </div>
                        @if(in_array($package->package_name, $installedAliases, true))
                            <span class="rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-700 dark:bg-green-700/20 dark:text-green-300">Installed</span>
                        @endif
                    </div>

                    <p class="mt-3 text-sm text-zinc-600 dark:text-zinc-400">{{ $package->description }}</p>

                    <div class="mt-4 flex flex-wrap items-center gap-2 text-xs">
                        <span class="rounded-full bg-purple-100 px-2 py-0.5 font-medium text-purple-700 dark:bg-purple-700/20 dark:text-purple-300">{{ ucfirst($package->license_type) }}</span>
                        <span class="text-zinc-500 dark:text-zinc-400">
                            {{ $package->isFree() ? 'Free' : '€'.$package->price }}
                        </span>
                        <span class="text-zinc-500 dark:text-zinc-400">{{ $package->downloads }} downloads</span>
                        @if($package->is_verified)
                            <span class="text-zinc-500 dark:text-zinc-400">Verified</span>
                        @endif
                    </div>

                    <div class="mt-4 flex items-center gap-3 text-sm">
                        @if($package->repository_url)
                            <a href="{{ $package->repository_url }}" target="_blank" rel="noopener" class="font-medium text-purple-700 hover:underline dark:text-purple-300">Source</a>
                        @endif
                        @if($package->documentation_url)
                            <a href="{{ $package->documentation_url }}" target="_blank" rel="noopener" class="font-medium text-purple-700 hover:underline dark:text-purple-300">Docs</a>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</div>
