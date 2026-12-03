<div class="space-y-3">
    <div>
        <p class="text-sm font-medium text-zinc-900 dark:text-white">Preview URL</p>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">View the site on the server IP before DNS points to it. Works over http only and can be removed at any time.</p>
    </div>
    @if ($url)
        <a href="{{ $url }}" target="_blank" rel="noopener noreferrer"
            class="block truncate px-3 py-2 rounded-lg bg-zinc-100 dark:bg-zinc-800 text-sm text-purple-700 dark:text-purple-300 font-mono hover:underline">{{ $url }}</a>
    @else
        <p class="text-xs text-zinc-500 dark:text-zinc-400">No preview URL is active.</p>
    @endif
    <button type="button" wire:click="toggle" wire:loading.attr="disabled"
        class="px-4 py-2.5 bg-zinc-950 hover:bg-zinc-800 dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-100 text-white font-semibold rounded-lg text-sm transition-colors">
        {{ $url ? 'Remove preview' : 'Create preview' }}
    </button>
    @if ($message)
        <p class="text-xs {{ str_starts_with($message, 'Could') ? 'text-red-600' : 'text-green-600' }}">{{ $message }}</p>
    @endif
</div>
