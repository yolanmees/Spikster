<div class="space-y-3">
    <div class="flex flex-wrap items-end gap-2">
        <label class="text-sm text-gray-600 dark:text-gray-300" for="replace-from-{{ $wordpress->getKey() }}">Old domain</label>
        <input id="replace-from-{{ $wordpress->getKey() }}" type="text" wire:model="from"
               class="min-w-0 flex-1 rounded border border-zinc-300 bg-white px-3 py-2 font-mono text-sm dark:border-zinc-600 dark:bg-zinc-800"
               placeholder="old.example.com">
        <label class="text-sm text-gray-600 dark:text-gray-300" for="replace-to-{{ $wordpress->getKey() }}">New domain</label>
        <input id="replace-to-{{ $wordpress->getKey() }}" type="text" wire:model="to"
               class="min-w-0 flex-1 rounded border border-zinc-300 bg-white px-3 py-2 font-mono text-sm dark:border-zinc-600 dark:bg-zinc-800"
               placeholder="new.example.com">
        <button type="button" wire:click="preview" class="rounded bg-zinc-600 px-3 py-2 text-sm text-white">Preview</button>
        <button type="button" wire:click="apply" class="rounded bg-blue-600 px-3 py-2 text-sm text-white">Replace</button>
    </div>
    <p class="text-xs text-gray-500 dark:text-gray-400">A preview runs first. A database backup is saved before the replace.</p>

    @if ($message !== '')
        <p class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
    @endif

    @if ($output !== '')
        <pre class="max-h-64 overflow-auto rounded bg-zinc-100 p-3 text-xs dark:bg-zinc-800">{{ $output }}</pre>
    @endif

    @if ($backup !== '')
        <p class="text-xs text-green-700 dark:text-green-400">Backup: <span class="font-mono">{{ $backup }}</span></p>
    @endif

    @if ($applied)
        <p class="text-sm text-green-700 dark:text-green-400">Domain replaced.</p>
    @endif
</div>
