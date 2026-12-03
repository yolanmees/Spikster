<div class="space-y-3">
    <div>
        <p class="text-sm font-medium text-zinc-900 dark:text-white">Index file order</p>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">Pick which file nginx serves when a visitor opens a folder. Leave empty for the nginx default.</p>
    </div>

    <div class="flex flex-wrap gap-2">
        <button type="button" wire:click="usePreset('default')"
            class="px-2.5 py-1 text-xs rounded-lg bg-zinc-100 text-zinc-700 hover:bg-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-700">Default</button>
        <button type="button" wire:click="usePreset('php')"
            class="px-2.5 py-1 text-xs rounded-lg bg-zinc-100 text-zinc-700 hover:bg-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-700">PHP first</button>
        <button type="button" wire:click="usePreset('html')"
            class="px-2.5 py-1 text-xs rounded-lg bg-zinc-100 text-zinc-700 hover:bg-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-700">HTML first</button>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <input type="text" wire:model="order" wire:loading.attr="disabled" autocomplete="off"
            placeholder="index.php index.html index.htm"
            class="flex-1 min-w-0 px-3 py-2 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 text-zinc-950 dark:text-white font-mono text-sm focus:ring-2 focus:ring-purple-700 focus:border-transparent" />
        <button type="button" wire:click="save" wire:loading.attr="disabled"
            class="shrink-0 px-3 py-2 text-sm rounded-lg bg-zinc-950 text-white font-medium hover:bg-zinc-800 dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-100 disabled:opacity-50">
            Save
        </button>
    </div>

    @if ($site->index_order)
        <p class="text-xs text-zinc-500 dark:text-zinc-400">Current order: <code class="font-mono">{{ $site->index_order }}</code></p>
    @endif

    @if ($message)
        <p class="text-xs {{ str_starts_with($message, 'Could') || str_starts_with($message, 'Invalid') || str_starts_with($message, 'Duplicate') || str_starts_with($message, 'Use at most') ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400' }}">{{ $message }}</p>
    @endif
</div>
