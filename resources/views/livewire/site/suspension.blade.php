<div class="flex items-center justify-between gap-4">
    <div>
        <p class="text-sm font-medium text-zinc-900 dark:text-white">Site suspension</p>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">Block all visitors and show a suspended page until you reactivate the site.</p>
    </div>
    <button type="button" wire:click="toggle" wire:loading.attr="disabled"
        class="shrink-0 px-3 py-1.5 text-sm rounded-lg font-medium transition-colors {{ $site->suspended ? 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300' : 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300' }}">
        {{ $site->suspended ? 'Suspended' : 'Active' }}
    </button>

    @if ($message)
        <p class="w-full text-xs {{ str_starts_with($message, 'Could') ? 'text-red-600' : 'text-green-600' }}">{{ $message }}</p>
    @endif
</div>
