<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-sm font-medium text-zinc-900 dark:text-white">Full page cache</p>
            <p class="text-xs text-zinc-500 dark:text-zinc-400">Cache whole pages in nginx. Logged in WordPress users bypass the cache.</p>
        </div>
        <select wire:model="ttl"
            class="rounded-lg border-zinc-300 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
            <option value="0">Off</option>
            <option value="60">1 minute</option>
            <option value="300">5 minutes</option>
            <option value="3600">1 hour</option>
            <option value="86400">1 day</option>
        </select>
    </div>

    <div class="flex items-center gap-3">
        <button type="button" wire:click="save" wire:loading.attr="disabled"
            class="px-3 py-1.5 text-sm rounded-lg font-medium bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50">
            Save
        </button>

        @if ($message)
            <p class="text-xs {{ str_starts_with($message, 'Could') ? 'text-red-600' : 'text-green-600' }}">{{ $message }}</p>
        @endif
    </div>
</div>
