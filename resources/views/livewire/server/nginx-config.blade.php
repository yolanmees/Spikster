<div class="space-y-3">
    <p class="text-sm text-zinc-600 dark:text-zinc-400">
        Check the nginx config before you reload it. Reload runs only when the test passes.
    </p>

    <div class="flex flex-wrap gap-2">
        <button type="button" wire:click="test" wire:loading.attr="disabled"
            class="inline-flex items-center justify-center px-4 py-2.5 bg-zinc-950 hover:bg-zinc-800 dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-100 text-white text-sm font-semibold rounded-lg disabled:opacity-50">
            Test config
        </button>
        <button type="button" wire:click="reload" wire:loading.attr="disabled"
            class="inline-flex items-center justify-center px-4 py-2.5 border border-zinc-200 dark:border-zinc-700 hover:bg-zinc-50 dark:hover:bg-zinc-800 text-sm font-semibold rounded-lg disabled:opacity-50">
            Test and reload
        </button>
    </div>

    @if ($output)
        <pre class="max-h-40 overflow-auto rounded-lg bg-zinc-100 dark:bg-zinc-800 p-3 text-xs text-zinc-700 dark:text-zinc-300">{{ $output }}</pre>
    @endif

    @if ($error)
        <p class="text-sm text-red-600 dark:text-red-400">{{ $error }}</p>
    @endif

    @if ($message)
        <p class="text-sm {{ $messageType === 'success' ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400' }}">{{ $message }}</p>
    @endif
</div>
