<div>
    @if($offline)
        <p class="text-xs text-amber-600 dark:text-amber-400">Store offline. Showing cached data.</p>
    @endif

    @if(empty($apps))
        <p class="text-sm text-zinc-500">No installed apps.</p>
    @else
        <ul class="space-y-2">
            @foreach($apps as $app)
                <li class="flex items-center justify-between text-sm">
                    <span class="text-zinc-900 dark:text-white">{{ $app['name'] }}</span>
                    <span class="text-xs text-zinc-500">
                        {{ $app['installed_version'] ?? 'n/a' }}
                        @if($app['has_update'])
                            <span class="ml-1 rounded bg-amber-100 px-1 text-[0.6rem] text-amber-700">update {{ $app['available_version'] }}</span>
                        @endif
                        <span class="ml-2 text-zinc-400">({{ $app['source'] }})</span>
                    </span>
                </li>
            @endforeach
        </ul>
    @endif
</div>
