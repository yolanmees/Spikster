<div class="space-y-3">
    <form wire:submit="run" class="flex flex-wrap items-center gap-2">
        <label class="text-sm text-gray-600 dark:text-gray-300" for="wp-command-{{ $wordpress->getKey() }}">Command</label>
        <input id="wp-command-{{ $wordpress->getKey() }}" type="text" wire:model="command"
               class="min-w-0 flex-1 rounded border border-zinc-300 bg-white px-3 py-2 font-mono text-sm dark:border-zinc-600 dark:bg-zinc-800"
               placeholder="plugin list">
        <button type="submit" class="rounded bg-blue-600 px-3 py-2 text-sm text-white">Run</button>
    </form>
    <p class="text-xs text-gray-500 dark:text-gray-400">Only read commands such as plugin list, theme list and core status are allowed.</p>

    @if ($message !== '')
        <p class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
    @endif

    @if ($output !== '')
        <pre class="max-h-64 overflow-auto rounded bg-zinc-100 p-3 text-xs dark:bg-zinc-800">{{ $output }}</pre>
    @endif
</div>
