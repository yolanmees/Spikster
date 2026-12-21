<div>
    @if($offline)
        <p class="text-xs text-amber-600 dark:text-amber-400">Store offline. Showing cached data.</p>
    @endif

    @if(empty($updates))
        <p class="text-sm text-zinc-500">All packages are up to date.</p>
    @else
        <div class="mb-2">
            <button wire:click="updateAll" class="rounded bg-purple-700 px-3 py-1 text-xs text-white">Update all</button>
        </div>
        <ul class="space-y-2">
            @foreach($updates as $update)
                <li class="flex items-center justify-between text-sm">
                    <span class="text-zinc-900 dark:text-white">{{ $update['display_name'] }}</span>
                    <span class="text-xs text-zinc-500">{{ $update['current_version'] }} → {{ $update['available_version'] }}</span>
                </li>
            @endforeach
        </ul>
    @endif

    @if(!empty($results))
        <ul class="mt-3 space-y-1 text-xs">
            @foreach($results as $result)
                <li class="{{ $result['status'] === 'success' ? 'text-green-600' : 'text-red-600' }}">{{ $result['key'] }}: {{ $result['message'] }}</li>
            @endforeach
        </ul>
    @endif
</div>
