<div>
    @if($offline)
        <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-900/20 dark:text-amber-200">
            Store is offline. Showing cached catalog.
        </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @foreach($packages as $package)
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

    @if(empty($packages))
        <p class="text-sm text-zinc-500">No packages available.</p>
    @endif
</div>
