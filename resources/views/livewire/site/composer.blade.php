<div class="space-y-3">
    <p class="text-xs text-zinc-500 dark:text-zinc-400">
        Run Composer in the site root. Only install and update are allowed. A long run may stop after 60 seconds.
    </p>

    <div class="flex flex-wrap items-center gap-2">
        <select wire:model="action"
            class="px-3 py-1.5 text-sm rounded-lg border border-zinc-300 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
            <option value="install">Install</option>
            <option value="update">Update</option>
        </select>
        <button type="button" wire:click="run" wire:loading.attr="disabled"
            class="px-3 py-1.5 text-sm rounded-lg font-medium bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50">
            Run Composer
        </button>
    </div>

    @if ($message)
        <p class="text-xs {{ str_ends_with($message, 'finished.') ? 'text-green-600 dark:text-green-400' : 'text-red-600 dark:text-red-400' }}">{{ $message }}</p>
    @endif

    @if ($output !== '')
        <pre class="max-h-48 overflow-auto rounded-lg bg-zinc-900 p-3 text-xs text-zinc-100 whitespace-pre-wrap">{{ $output }}</pre>
    @endif
</div>
