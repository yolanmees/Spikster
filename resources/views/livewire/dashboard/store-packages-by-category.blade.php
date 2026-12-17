<div>
    @if($offline)
        <p class="text-xs text-amber-600 dark:text-amber-400">Store offline. Showing cached data.</p>
    @endif

    @forelse($groups as $category => $packages)
        <div class="mb-4">
            <h4 class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ $category }}</h4>
            <ul class="mt-1 space-y-1">
                @foreach($packages as $package)
                    <li class="text-sm text-zinc-900 dark:text-white">{{ $package['display_name'] ?? $package['key'] }}</li>
                @endforeach
            </ul>
        </div>
    @empty
        <p class="text-sm text-zinc-500">No packages available.</p>
    @endforelse
</div>
