<div class="space-y-3">
    @if (! ($status['available'] ?? false))
        <p class="text-sm text-zinc-600 dark:text-zinc-400">Replication status is not available on this database server.</p>
    @elseif (! ($status['configured'] ?? false))
        <p class="text-sm text-zinc-600 dark:text-zinc-400">No replica is configured on this database server.</p>
    @else
        <div class="flex items-center justify-between gap-3">
            <span class="text-sm font-medium text-zinc-700 dark:text-zinc-200">Replica</span>
            @if ($status['healthy'])
                <span class="rounded-full bg-green-100 px-2.5 py-1 text-xs font-semibold text-green-800 dark:bg-green-900/30 dark:text-green-300">Running</span>
            @else
                <span class="rounded-full bg-red-100 px-2.5 py-1 text-xs font-semibold text-red-800 dark:bg-red-900/30 dark:text-red-300">Problem</span>
            @endif
        </div>

        <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
            <dt class="text-zinc-500 dark:text-zinc-400">Source</dt>
            <dd class="text-zinc-800 dark:text-zinc-100">{{ $status['source_host'] !== '' ? $status['source_host'] : 'Unknown' }}</dd>

            <dt class="text-zinc-500 dark:text-zinc-400">IO thread</dt>
            <dd class="text-zinc-800 dark:text-zinc-100">{{ $status['io_running'] !== '' ? $status['io_running'] : 'Unknown' }}</dd>

            <dt class="text-zinc-500 dark:text-zinc-400">SQL thread</dt>
            <dd class="text-zinc-800 dark:text-zinc-100">{{ $status['sql_running'] !== '' ? $status['sql_running'] : 'Unknown' }}</dd>

            <dt class="text-zinc-500 dark:text-zinc-400">Lag</dt>
            <dd class="text-zinc-800 dark:text-zinc-100">{{ $status['seconds_behind'] === null ? 'Unknown' : $status['seconds_behind'].' seconds' }}</dd>
        </dl>

        @if ($status['last_error'] !== '')
            <p class="break-words rounded-lg bg-red-50 p-3 text-xs text-red-800 dark:bg-red-950/30 dark:text-red-300">{{ $status['last_error'] }}</p>
        @endif
    @endif

    <button wire:click="load" wire:loading.attr="disabled" type="button"
        class="inline-flex items-center justify-center rounded-lg border border-zinc-300 px-3 py-2 text-sm font-medium text-zinc-700 transition-colors hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800">
        Refresh
    </button>
</div>
