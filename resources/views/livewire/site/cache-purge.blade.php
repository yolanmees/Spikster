<div class="space-y-2">
    <p class="text-sm text-zinc-500 dark:text-zinc-400">
        Remove cached pages for this site from Cloudflare. Use this after a deploy or a content change.
    </p>
    <button type="button" wire:click="purge" wire:loading.attr="disabled"
        @disabled(! $configured || $busy)
        class="px-4 py-2.5 bg-zinc-950 hover:bg-zinc-800 dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-100 text-white font-semibold rounded-lg transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
        Purge cache
    </button>
    @if (! $configured)
        <p class="text-xs text-zinc-500 dark:text-zinc-400">Add a Cloudflare token in Settings first.</p>
    @endif
    @if ($message)
        <p class="text-xs {{ str_starts_with($message, 'Could') ? 'text-red-600' : 'text-green-600' }}">{{ $message }}</p>
    @endif
</div>
