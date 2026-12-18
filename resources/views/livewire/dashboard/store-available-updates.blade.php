<div>
    @if($offline)
        <p class="text-xs text-amber-600 dark:text-amber-400">Store offline. Showing cached data.</p>
    @endif

    @if(empty($updates))
        <p class="text-sm text-zinc-500">All packages are up to date.</p>
    @else
        <ul class="space-y-2">
            @foreach($updates as $update)
                <li class="flex items-center justify-between text-sm">
                    <span class="text-zinc-900 dark:text-white">{{ $update['display_name'] }}</span>
                    <span class="text-xs text-zinc-500">{{ $update['current_version'] }} → {{ $update['available_version'] }}</span>
                </li>
            @endforeach
        </ul>
    @endif
</div>
