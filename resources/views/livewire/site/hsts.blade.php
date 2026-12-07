<div class="flex items-center justify-between gap-4">
    <div>
        <p class="text-sm font-medium text-zinc-900 dark:text-white">HSTS header</p>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">Tell browsers to use HTTPS for this site and its subdomains for one year. Needs a valid certificate.</p>
    </div>
    <button type="button" wire:click="toggle" wire:loading.attr="disabled"
        class="shrink-0 px-3 py-1.5 text-sm rounded-lg font-medium transition-colors {{ $site->hsts ? 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-300' : 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300' }}">
        {{ $site->hsts ? 'On' : 'Off' }}
    </button>

    @if ($message)
        <p class="w-full text-xs {{ str_starts_with($message, 'Could') ? 'text-red-600' : 'text-green-600' }}">{{ $message }}</p>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-3 w-full pt-3 mt-1 border-t border-zinc-200 dark:border-zinc-700">
        <div>
            <p class="text-sm font-medium text-zinc-900 dark:text-white">HSTS max age</p>
            <p class="text-xs text-zinc-500 dark:text-zinc-400">How long browsers remember HTTPS, in seconds. Zero to {{ App\Services\HstsService::MAX_MAX_AGE }} seconds.</p>
            @error('maxAge')
                <p class="text-xs text-red-600">{{ $message }}</p>
            @enderror
        </div>
        <div class="flex items-center gap-2">
            <input type="number" min="0" max="{{ App\Services\HstsService::MAX_MAX_AGE }}" wire:model="maxAge"
                class="w-32 px-2 py-1.5 text-sm rounded-lg border border-zinc-300 dark:border-zinc-600 bg-white dark:bg-zinc-800 text-zinc-900 dark:text-white">
            <button type="button" wire:click="saveMaxAge" wire:loading.attr="disabled"
                class="shrink-0 px-3 py-1.5 text-sm rounded-lg font-medium bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300 transition-colors">
                Save
            </button>
        </div>
    </div>
</div>
