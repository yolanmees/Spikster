<div class="space-y-3">
    <div>
        <p class="text-sm font-medium text-zinc-900 dark:text-white">Custom error pages</p>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">
            Show your own HTML page for these status codes. Leave a box empty to use the default page.
            The 503 page is also used during maintenance mode.
        </p>
    </div>

    <div class="space-y-3">
        <label class="block">
            <span class="mb-1 block text-xs font-medium text-zinc-700 dark:text-zinc-300">403 Forbidden</span>
            <textarea wire:model="page403" rows="3" maxlength="65536"
                class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 font-mono text-xs text-zinc-900 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white"
                placeholder="<!DOCTYPE html><html><body><h1>Access denied</h1></body></html>"></textarea>
        </label>
        <label class="block">
            <span class="mb-1 block text-xs font-medium text-zinc-700 dark:text-zinc-300">404 Not Found</span>
            <textarea wire:model="page404" rows="3" maxlength="65536"
                class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 font-mono text-xs text-zinc-900 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white"
                placeholder="<!DOCTYPE html><html><body><h1>Page not found</h1></body></html>"></textarea>
        </label>
        <label class="block">
            <span class="mb-1 block text-xs font-medium text-zinc-700 dark:text-zinc-300">500 Server Error</span>
            <textarea wire:model="page500" rows="3" maxlength="65536"
                class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 font-mono text-xs text-zinc-900 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white"
                placeholder="<!DOCTYPE html><html><body><h1>Something went wrong</h1></body></html>"></textarea>
        </label>
        <label class="block">
            <span class="mb-1 block text-xs font-medium text-zinc-700 dark:text-zinc-300">502 Bad Gateway</span>
            <textarea wire:model="page502" rows="3" maxlength="65536"
                class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 font-mono text-xs text-zinc-900 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white"
                placeholder="<!DOCTYPE html><html><body><h1>Bad gateway</h1></body></html>"></textarea>
        </label>
        <label class="block">
            <span class="mb-1 block text-xs font-medium text-zinc-700 dark:text-zinc-300">503 Service Unavailable</span>
            <textarea wire:model="page503" rows="3" maxlength="65536"
                class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 font-mono text-xs text-zinc-900 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white"
                placeholder="<!DOCTYPE html><html><body><h1>We will be back soon</h1></body></html>"></textarea>
        </label>
        <label class="block">
            <span class="mb-1 block text-xs font-medium text-zinc-700 dark:text-zinc-300">504 Gateway Timeout</span>
            <textarea wire:model="page504" rows="3" maxlength="65536"
                class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 font-mono text-xs text-zinc-900 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white"
                placeholder="<!DOCTYPE html><html><body><h1>Gateway timeout</h1></body></html>"></textarea>
        </label>
    </div>

    <button type="button" wire:click="save" wire:loading.attr="disabled"
        class="inline-flex items-center rounded-lg bg-zinc-950 px-3 py-1.5 text-sm font-medium text-white transition-colors hover:bg-zinc-800 dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-100 disabled:opacity-50">
        Save error pages
    </button>

    @if ($message)
        <p class="text-xs {{ str_starts_with($message, 'Could') ? 'text-red-600' : (str_contains($message, 'too large') || str_contains($message, 'Unsupported') || str_contains($message, 'must be text') ? 'text-red-600' : 'text-green-600') }}">{{ $message }}</p>
    @endif
</div>
