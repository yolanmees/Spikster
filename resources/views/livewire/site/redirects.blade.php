<div class="space-y-3">
    <div>
        <p class="text-sm font-medium text-zinc-900 dark:text-white">URL redirects</p>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">
            Send old paths to a new location. Use 301 for a permanent move and 302 for a temporary one.
            A source ending in <code class="font-mono">*</code> also matches everything below that path.
            The query string is always kept.
        </p>
    </div>

    @if ($redirects)
        <ul class="space-y-2">
            @foreach ($redirects as $index => $rule)
                <li class="flex items-center justify-between gap-2 rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 dark:border-zinc-700 dark:bg-zinc-900">
                    <div class="min-w-0 text-xs">
                        <span class="font-mono text-zinc-900 dark:text-white">{{ $rule['source'] }}</span>
                        <span class="mx-2 text-zinc-400">&rarr;</span>
                        <span class="font-mono break-all text-zinc-700 dark:text-zinc-300">{{ $rule['target'] }}</span>
                        <span class="ml-2 rounded bg-zinc-200 px-1.5 py-0.5 font-medium text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ $rule['type'] }}</span>
                    </div>
                    <button type="button" wire:click="removeRedirect({{ $index }})" wire:loading.attr="disabled"
                        class="shrink-0 text-xs text-zinc-500 hover:text-red-600 dark:text-zinc-400 dark:hover:text-red-400"
                        aria-label="Remove redirect from {{ $rule['source'] }}">&times;</button>
                </li>
            @endforeach
        </ul>
    @else
        <p class="text-xs text-zinc-500 dark:text-zinc-400">No redirects. All paths are served as they are.</p>
    @endif

    <div class="grid gap-2 sm:grid-cols-2">
        <label class="block">
            <span class="mb-1 block text-xs font-medium text-zinc-700 dark:text-zinc-300">Source path</span>
            <input type="text" wire:model="newSource" wire:keydown.enter="addRedirect"
                placeholder="/old or /blog*"
                class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-1.5 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-950 dark:text-white focus:ring-2 focus:ring-zinc-500" />
        </label>
        <label class="block">
            <span class="mb-1 block text-xs font-medium text-zinc-700 dark:text-zinc-300">Target path or URL</span>
            <input type="text" wire:model="newTarget" wire:keydown.enter="addRedirect"
                placeholder="/new or https://example.org/new"
                class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-1.5 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-950 dark:text-white focus:ring-2 focus:ring-zinc-500" />
        </label>
    </div>

    <div class="flex items-center gap-2">
        <select wire:model="newType"
            class="rounded-lg border border-zinc-300 bg-white px-3 py-1.5 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
            <option value="301">301 Permanent</option>
            <option value="302">302 Temporary</option>
        </select>
        <button type="button" wire:click="addRedirect" wire:loading.attr="disabled"
            class="px-3 py-1.5 text-sm rounded-lg font-medium bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300 hover:bg-zinc-200 dark:hover:bg-zinc-700">
            Add rule
        </button>
        <button type="button" wire:click="save" wire:loading.attr="disabled"
            class="px-3 py-1.5 text-sm rounded-lg font-medium bg-zinc-950 text-white hover:bg-zinc-800 dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-100 disabled:opacity-50">
            Save redirects
        </button>
    </div>

    @if ($message)
        <p class="text-xs {{ $error ? 'text-red-600' : 'text-green-600' }}">{{ $message }}</p>
    @endif
</div>
