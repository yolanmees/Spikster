<div class="space-y-3">
    <div>
        <p class="text-sm font-medium text-zinc-900 dark:text-white">Request filter</p>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">Deny listed IP addresses or networks for this site. One entry per line. Leave empty to remove the filter.</p>
    </div>
    <textarea wire:model="entries" rows="4" aria-label="Blocked IP addresses"
        placeholder="203.0.113.7
10.0.0.0/8"
        class="w-full px-4 py-2.5 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 text-zinc-950 dark:text-white text-sm font-mono focus:ring-2 focus:ring-purple-700 focus:border-transparent transition-all"></textarea>
    <button type="button" wire:click="save" wire:loading.attr="disabled"
        class="px-4 py-2.5 bg-zinc-950 hover:bg-zinc-800 dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-100 text-white font-semibold rounded-lg text-sm transition-colors">
        Save filter
    </button>
    @if ($message)
        <p class="text-xs {{ str_starts_with($message, 'Could') || str_contains($message, 'Invalid') ? 'text-red-600' : 'text-green-600' }}">{{ $message }}</p>
    @endif
</div>
