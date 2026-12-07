<div class="space-y-4">
    <div>
        <p class="text-sm font-medium text-zinc-900 dark:text-white">Queue worker</p>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">
            Run artisan queue:work for this site with supervisor. Use a queue name like default and choose how many processes to start.
        </p>
        @if ($site->queue_status)
            <p class="mt-1 text-xs text-green-600 dark:text-green-400">Status: running</p>
        @else
            <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Status: stopped</p>
        @endif
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
        <input type="text" wire:model="queue" placeholder="default"
            class="w-full rounded-lg border-zinc-300 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
        <input type="number" wire:model="processes" min="1" max="16"
            class="w-full rounded-lg border-zinc-300 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
    </div>

    <div class="flex items-center gap-3">
        <button type="button" wire:click="start" wire:loading.attr="disabled"
            class="px-3 py-1.5 text-sm rounded-lg font-medium bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50">
            Start worker
        </button>
        <button type="button" wire:click="stop" wire:loading.attr="disabled"
            class="px-3 py-1.5 text-sm rounded-lg font-medium bg-zinc-100 text-zinc-700 hover:bg-zinc-200 disabled:opacity-50 dark:bg-zinc-800 dark:text-zinc-300">
            Stop worker
        </button>

        @if ($message)
            <p class="text-xs {{ str_ends_with($message, 'failed.') || str_contains($message, 'Invalid') || str_contains($message, 'Cannot') ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400' }}">{{ $message }}</p>
        @endif
    </div>

    @if ($output !== '')
        <pre class="max-h-48 overflow-auto rounded-lg bg-zinc-900 p-3 text-xs text-zinc-100 whitespace-pre-wrap">{{ $output }}</pre>
    @endif
</div>
