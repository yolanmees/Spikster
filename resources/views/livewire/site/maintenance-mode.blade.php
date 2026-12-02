<div class="flex items-center justify-between gap-4">
    <div>
        <p class="text-sm font-medium text-zinc-900 dark:text-white">Maintenance page</p>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">Reply with 503 to all visitors while you work on the site.</p>
    </div>
    <button type="button" wire:click="toggle" wire:loading.attr="disabled"
        class="shrink-0 px-3 py-1.5 text-sm rounded-lg font-medium transition-colors {{ $site->maintenance_mode ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300' : 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300' }}">
        {{ $site->maintenance_mode ? 'On' : 'Off' }}
    </button>

    @if ($message)
        <p class="w-full text-xs {{ str_starts_with($message, 'Could') ? 'text-red-600' : 'text-green-600' }}">{{ $message }}</p>
    @endif
</div>
