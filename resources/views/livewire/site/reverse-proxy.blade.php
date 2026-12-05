<div class="space-y-4">
    <div>
        <p class="text-sm font-medium text-zinc-900 dark:text-white">Reverse proxy target</p>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">Send requests to a local app, for example http://127.0.0.1:3000. Only local addresses are allowed. WebSocket upgrades are forwarded.</p>
    </div>

    <input type="text" wire:model="target" placeholder="http://127.0.0.1:3000"
        class="w-full rounded-lg border-zinc-300 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">

    <div class="flex items-center gap-3">
        <button type="button" wire:click="save" wire:loading.attr="disabled"
            class="px-3 py-1.5 text-sm rounded-lg font-medium bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50">
            Save
        </button>
        <button type="button" wire:click="clear" wire:loading.attr="disabled"
            class="px-3 py-1.5 text-sm rounded-lg font-medium bg-zinc-100 text-zinc-700 hover:bg-zinc-200 disabled:opacity-50 dark:bg-zinc-800 dark:text-zinc-300">
            Clear
        </button>

        @if ($message)
            <p class="text-xs {{ str_starts_with($message, 'Could') ? 'text-red-600' : 'text-green-600' }}">{{ $message }}</p>
        @endif
    </div>
</div>
