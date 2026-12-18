<div>
    @if($offline)
        <p class="text-xs text-amber-600 dark:text-amber-400">Store offline. Showing cached data.</p>
    @endif

    @if(empty($packages))
        <p class="text-sm text-zinc-500">No packages available.</p>
    @else
        <ul class="space-y-2">
            @foreach($packages as $package)
                <li class="flex items-center justify-between text-sm">
                    <span class="text-zinc-900 dark:text-white">{{ $package['display_name'] ?? $package['key'] }}</span>
                    <span class="text-xs text-zinc-500">{{ $package['category'] ?? '' }}</span>
                </li>
            @endforeach
        </ul>
    @endif
</div>
