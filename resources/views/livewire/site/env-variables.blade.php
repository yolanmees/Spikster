<div class="space-y-4">
    <p class="text-xs text-zinc-500 dark:text-zinc-400">
        Values are encrypted in the database. Managed variables are written to the site .env file. Secret values stay hidden here.
    </p>

    @if (count($variables) > 0)
        <div class="space-y-2">
            @foreach ($variables as $variable)
                <div class="flex items-center justify-between gap-3 rounded-lg bg-zinc-50 dark:bg-zinc-800 px-3 py-2">
                    <div class="min-w-0">
                        <p class="font-mono text-sm text-zinc-900 dark:text-white">{{ $variable->key }}</p>
                        <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">
                            {{ $variable->secret ? 'Hidden secret' : $variable->value }}
                        </p>
                    </div>
                    <button type="button" wire:click="remove('{{ $variable->key }}')" wire:loading.attr="disabled"
                        class="shrink-0 px-2 py-1 text-xs rounded-lg bg-zinc-200 text-zinc-700 hover:bg-zinc-300 dark:bg-zinc-700 dark:text-zinc-200">
                        Remove
                    </button>
                </div>
            @endforeach
        </div>
    @else
        <p class="text-xs text-zinc-500 dark:text-zinc-400">No variables yet.</p>
    @endif

    <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
        <input type="text" wire:model="variableKey" placeholder="APP_ENV"
            class="px-3 py-2 rounded-lg border border-zinc-300 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-white" />
        <input type="text" wire:model="variableValue" placeholder="Value"
            class="px-3 py-2 rounded-lg border border-zinc-300 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-white" />
        <button type="button" wire:click="$toggle('secret')" wire:loading.attr="disabled"
            class="px-3 py-2 text-sm rounded-lg font-medium {{ $secret ? 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-300' : 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300' }}">
            Secret: {{ $secret ? 'On' : 'Off' }}
        </button>
    </div>

    <div class="flex items-center gap-3">
        <button type="button" wire:click="add" wire:loading.attr="disabled"
            class="px-3 py-1.5 text-sm rounded-lg font-medium bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50">
            Add variable
        </button>

        @if ($message)
            <p class="text-xs {{ str_starts_with($message, 'Environment') ? 'text-green-600' : 'text-red-600' }}">{{ $message }}</p>
        @endif
    </div>
</div>
