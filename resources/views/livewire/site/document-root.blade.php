<div class="space-y-3">
    <div>
        <p class="text-sm font-medium text-zinc-900 dark:text-white">Document root</p>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">Choose the folder nginx serves. Paths are relative to /home/{{ $site->username }}/web. Leave empty for the site home.</p>
    </div>

    <div class="flex flex-wrap gap-2">
        <button type="button" wire:click="usePreset('site')"
            class="px-2.5 py-1 text-xs rounded-lg bg-zinc-100 text-zinc-700 hover:bg-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-700">Site home</button>
        <button type="button" wire:click="usePreset('public')"
            class="px-2.5 py-1 text-xs rounded-lg bg-zinc-100 text-zinc-700 hover:bg-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-700">/public</button>
        <button type="button" wire:click="usePreset('web')"
            class="px-2.5 py-1 text-xs rounded-lg bg-zinc-100 text-zinc-700 hover:bg-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-700">/web</button>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <input type="text" wire:model="root" wire:loading.attr="disabled" autocomplete="off"
            placeholder="/public"
            class="flex-1 min-w-0 px-3 py-2 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 text-zinc-950 dark:text-white font-mono text-sm focus:ring-2 focus:ring-purple-700 focus:border-transparent" />
        <button type="button" wire:click="save" wire:loading.attr="disabled"
            class="shrink-0 px-3 py-2 text-sm rounded-lg bg-zinc-950 text-white font-medium hover:bg-zinc-800 dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-100 disabled:opacity-50">
            Save
        </button>
    </div>

    <p class="text-xs text-zinc-500 dark:text-zinc-400">Current root: <code class="font-mono">/home/{{ $site->username }}/web{{ $site->basepath }}</code></p>

    @if ($message)
        <p class="text-xs {{ str_starts_with($message, 'Could') || str_starts_with($message, 'Invalid') || str_starts_with($message, 'Use ') || str_starts_with($message, 'Cannot ') ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400' }}">{{ $message }}</p>
    @endif
</div>
