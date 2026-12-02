<div class="space-y-3">
    <div>
        <p class="text-sm font-medium text-zinc-900 dark:text-white">Maintenance bypass IPs</p>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">These IPs can still open the site while maintenance is on. Only the direct client IP is checked, not proxy headers.</p>
    </div>

    @if ($ips)
        <ul class="flex flex-wrap gap-2">
            @foreach ($ips as $ip)
                <li class="inline-flex items-center gap-1 px-2 py-1 text-xs rounded-lg bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">
                    <span class="font-mono">{{ $ip }}</span>
                    <button type="button" wire:click="removeIp('{{ $ip }}')" wire:loading.attr="disabled"
                        class="ml-1 text-zinc-500 hover:text-red-600 dark:text-zinc-400 dark:hover:text-red-400"
                        aria-label="Remove {{ $ip }}">&times;</button>
                </li>
            @endforeach
        </ul>
    @else
        <p class="text-xs text-zinc-500 dark:text-zinc-400">No bypass IPs. All visitors see the maintenance page.</p>
    @endif

    <div class="flex items-center gap-2">
        <input type="text" wire:model="newIp" wire:keydown.enter="addIp"
            placeholder="203.0.113.10 or 2001:db8::1"
            class="flex-1 min-w-0 px-3 py-1.5 text-sm rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-950 text-zinc-900 dark:text-white focus:ring-2 focus:ring-zinc-500" />
        <button type="button" wire:click="addIp" wire:loading.attr="disabled"
            class="shrink-0 px-3 py-1.5 text-sm rounded-lg font-medium bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300 hover:bg-zinc-200 dark:hover:bg-zinc-700">
            Add IP
        </button>
    </div>

    @if ($errors->has('newIp'))
        <p class="text-xs text-red-600">{{ $errors->first('newIp') }}</p>
    @endif

    @if ($message && ! $errors->has('newIp'))
        <p class="text-xs {{ $error ? 'text-red-600' : 'text-green-600' }}">{{ $message }}</p>
    @endif
</div>
