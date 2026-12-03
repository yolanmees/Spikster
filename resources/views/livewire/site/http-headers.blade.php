<div class="space-y-3">
    <div>
        <p class="text-sm font-medium text-zinc-900 dark:text-white">Custom HTTP headers</p>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">
            Add response headers to this site, for example <code class="font-mono">X-Frame-Options</code>.
            Names and values are checked before they reach nginx. Security headers such as HSTS are managed elsewhere.
        </p>
    </div>

    @if ($headers)
        <ul class="space-y-2">
            @foreach ($headers as $index => $header)
                <li class="flex items-center justify-between gap-2 rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 dark:border-zinc-700 dark:bg-zinc-900">
                    <div class="min-w-0 text-xs">
                        <span class="font-mono text-zinc-900 dark:text-white">{{ $header['name'] }}</span>
                        <span class="mx-2 text-zinc-400">:</span>
                        <span class="font-mono break-all text-zinc-700 dark:text-zinc-300">{{ $header['value'] }}</span>
                    </div>
                    <button type="button" wire:click="removeHeader({{ $index }})" wire:loading.attr="disabled"
                        class="shrink-0 text-xs text-zinc-500 hover:text-red-600 dark:text-zinc-400 dark:hover:text-red-400"
                        aria-label="Remove header {{ $header['name'] }}">&times;</button>
                </li>
            @endforeach
        </ul>
    @else
        <p class="text-xs text-zinc-500 dark:text-zinc-400">No custom headers. Only the nginx defaults are sent.</p>
    @endif

    <div class="grid gap-2 sm:grid-cols-2">
        <label class="block">
            <span class="mb-1 block text-xs font-medium text-zinc-700 dark:text-zinc-300">Header name</span>
            <input type="text" wire:model="newName" wire:keydown.enter="addHeader"
                placeholder="X-Frame-Options"
                class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-1.5 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-950 dark:text-white focus:ring-2 focus:ring-zinc-500" />
        </label>
        <label class="block">
            <span class="mb-1 block text-xs font-medium text-zinc-700 dark:text-zinc-300">Value</span>
            <input type="text" wire:model="newValue" wire:keydown.enter="addHeader"
                placeholder="SAMEORIGIN"
                class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-1.5 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-950 dark:text-white focus:ring-2 focus:ring-zinc-500" />
        </label>
    </div>

    <div class="flex items-center gap-2">
        <button type="button" wire:click="addHeader" wire:loading.attr="disabled"
            class="px-3 py-1.5 text-sm rounded-lg font-medium bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300 hover:bg-zinc-200 dark:hover:bg-zinc-700">
            Add header
        </button>
        <button type="button" wire:click="save" wire:loading.attr="disabled"
            class="px-3 py-1.5 text-sm rounded-lg font-medium bg-zinc-950 text-white hover:bg-zinc-800 dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-100 disabled:opacity-50">
            Save headers
        </button>
    </div>

    @if ($message)
        <p class="text-xs {{ $error ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400' }}">{{ $message }}</p>
    @endif
</div>
