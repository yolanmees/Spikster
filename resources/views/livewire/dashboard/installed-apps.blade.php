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
                        @if($app['has_backup'] ?? false)
                            <span class="ml-1 text-[0.6rem] text-green-600">backup</span>
                        @endif
                        <button wire:click="requestUninstall('{{ $app['key'] }}')" class="ml-2 text-red-600 hover:underline">Uninstall</button>
                        @if($app['has_backup'] ?? false)
                            <button wire:click="requestRestore('{{ $app['key'] }}')" class="ml-2 text-blue-600 hover:underline">Restore</button>
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>
    @endif
    @if($pendingUninstall)
        <div class="mt-4 rounded-lg border border-zinc-200 bg-white p-3 dark:border-zinc-800 dark:bg-zinc-900">
            <p class="text-xs text-zinc-700 dark:text-zinc-300">Uninstall {{ $pendingUninstall['name'] ?? '' }} ({{ $pendingUninstall['installed_version'] ?? '' }})?</p>
            <div class="mt-2 flex gap-2">
                <button wire:click="confirmUninstall" class="rounded bg-red-600 px-3 py-1 text-xs text-white">Confirm</button>
                <button wire:click="cancelUninstall" class="rounded border border-zinc-300 px-3 py-1 text-xs">Cancel</button>
            </div>
        </div>
    @endif
    @if($uninstallError)
        <p class="mt-2 text-xs text-red-600">{{ $uninstallError }}</p>
    @endif

    @if($pendingRestore)
        <div class="mt-4 rounded-lg border border-zinc-200 bg-white p-3 dark:border-zinc-800 dark:bg-zinc-900">
            <p class="text-xs text-zinc-700 dark:text-zinc-300">Restore {{ $pendingRestore['name'] ?? '' }} to {{ $pendingRestore['target_version'] ?? '' }}?</p>
            <div class="mt-2 flex gap-2">
                <button wire:click="confirmRestore" class="rounded bg-blue-600 px-3 py-1 text-xs text-white">Confirm</button>
                <button wire:click="cancelRestore" class="rounded border border-zinc-300 px-3 py-1 text-xs">Cancel</button>
            </div>
        </div>
    @endif
    @if($restoreError)
        <p class="mt-2 text-xs text-red-600">{{ $restoreError }}</p>
    @endif
</div>