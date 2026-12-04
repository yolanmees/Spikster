<div class="flex items-center justify-between gap-4">
    <div>
        <p class="text-sm font-medium text-zinc-900 dark:text-white">Restart PHP FPM</p>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">Reload the PHP {{ $site->php }} pool that serves this site. Site files and settings stay as they are.</p>
    </div>
    <button type="button" wire:click="reload" wire:confirm="Reload PHP FPM for this site?"
        wire:loading.attr="disabled" wire:target="reload"
        class="shrink-0 px-3 py-1.5 text-sm rounded-lg font-medium bg-zinc-100 text-zinc-700 hover:bg-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-700">
        Reload FPM
    </button>

    @if ($message)
        <p class="w-full text-xs {{ str_starts_with($message, 'Could') || str_starts_with($message, 'Cannot') ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400' }}">{{ $message }}</p>
    @endif
</div>
