<div class="space-y-3">
    <div>
        <p class="text-sm font-medium text-zinc-900 dark:text-white">Rewrite rules</p>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">Send one request path to another path on this site. Both paths stay inside the site. Leave the list empty to remove all rules.</p>
    </div>

    @if ($rules)
        <ul class="space-y-1">
            @foreach ($rules as $index => $rule)
                <li class="flex items-center justify-between gap-2 rounded-lg bg-zinc-100 px-3 py-1.5 dark:bg-zinc-800">
                    <code class="font-mono text-xs text-zinc-800 dark:text-zinc-200">{{ $rule['source'] }} &rarr; {{ $rule['target'] }}</code>
                    <button type="button" wire:click="removeRule({{ $index }})" wire:loading.attr="disabled"
                        class="text-xs text-red-600 hover:text-red-800 dark:text-red-400">Remove</button>
                </li>
            @endforeach
        </ul>
    @endif

    <div class="flex flex-wrap items-center gap-2">
        <input type="text" wire:model="source" wire:loading.attr="disabled" autocomplete="off"
            placeholder="/old/path"
            class="flex-1 min-w-0 px-3 py-2 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 text-zinc-950 dark:text-white font-mono text-sm focus:ring-2 focus:ring-purple-700 focus:border-transparent" />
        <input type="text" wire:model="target" wire:loading.attr="disabled" autocomplete="off"
            placeholder="/new/path"
            class="flex-1 min-w-0 px-3 py-2 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 text-zinc-950 dark:text-white font-mono text-sm focus:ring-2 focus:ring-purple-700 focus:border-transparent" />
        <button type="button" wire:click="addRule" wire:loading.attr="disabled"
            class="shrink-0 px-3 py-2 text-sm rounded-lg bg-zinc-100 text-zinc-700 hover:bg-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-700">Add rule</button>
        <button type="button" wire:click="save" wire:loading.attr="disabled"
            class="shrink-0 px-3 py-2 text-sm rounded-lg bg-zinc-950 text-white font-medium hover:bg-zinc-800 dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-100 disabled:opacity-50">Save rewrite rules</button>
    </div>

    @if ($message)
        <p class="text-xs {{ str_starts_with($message, 'Could') || str_starts_with($message, 'Invalid') || str_starts_with($message, 'Too') || str_starts_with($message, 'Duplicate') || str_starts_with($message, 'Source') || str_starts_with($message, 'A rewrite') || str_starts_with($message, 'Each') || str_starts_with($message, 'Rewrite rules must') ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400' }}">{{ $message }}</p>
    @endif
</div>
