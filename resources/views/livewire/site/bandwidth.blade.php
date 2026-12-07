<div class="space-y-3">
    <div>
        <p class="text-sm font-medium text-zinc-900 dark:text-white">Traffic from nginx logs</p>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">Bytes sent to visitors of {{ $site->domain }}, counted from the access log.</p>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <select wire:model.live="days" wire:loading.attr="disabled"
            class="px-3 py-2 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 text-zinc-950 dark:text-white text-sm">
            <option value="7">Last 7 days</option>
            <option value="30">Last 30 days</option>
            <option value="90">Last 90 days</option>
        </select>
        <button type="button" wire:click="reload" wire:loading.attr="disabled"
            class="px-3 py-2 text-sm rounded-lg bg-zinc-950 text-white font-medium hover:bg-zinc-800 dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-100 disabled:opacity-50">
            Refresh
        </button>
    </div>

    @if ($error)
        <p class="text-xs text-red-600 dark:text-red-400">{{ $error }}</p>
    @elseif (! $stats['available'])
        <p class="text-xs text-zinc-500 dark:text-zinc-400">No access log for this site yet.</p>
    @else
        <div class="grid grid-cols-2 gap-3">
            <div class="p-3 rounded-lg bg-zinc-50 dark:bg-zinc-800/60">
                <p class="text-xs text-zinc-500 dark:text-zinc-400">Sent</p>
                <p class="text-lg font-semibold text-zinc-950 dark:text-white">{{ $total }}</p>
            </div>
            <div class="p-3 rounded-lg bg-zinc-50 dark:bg-zinc-800/60">
                <p class="text-xs text-zinc-500 dark:text-zinc-400">Requests</p>
                <p class="text-lg font-semibold text-zinc-950 dark:text-white">{{ number_format($stats['requests']) }}</p>
            </div>
        </div>
        @if ($stats['requests'] === 0)
            <p class="text-xs text-zinc-500 dark:text-zinc-400">No requests in this period.</p>
        @endif
    @endif
</div>
