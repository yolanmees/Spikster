<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-sm font-medium text-zinc-900 dark:text-white">Compression</p>
            <p class="text-xs text-zinc-500 dark:text-zinc-400">Gzip works on all nginx builds. Brotli needs nginx with the brotli module.</p>
        </div>
        <select wire:model="mode"
            class="rounded-lg border-zinc-300 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
            <option value="off">Off</option>
            <option value="gzip">Gzip</option>
            <option value="gzip+brotli">Gzip and Brotli</option>
        </select>
    </div>

    <div class="flex items-center justify-between gap-4">
        <div>
            <p class="text-sm font-medium text-zinc-900 dark:text-white">Browser cache for static files</p>
            <p class="text-xs text-zinc-500 dark:text-zinc-400">Cache images, styles, scripts and fonts for 30 days.</p>
        </div>
        <button type="button" wire:click="$toggle('browserCache')" wire:loading.attr="disabled"
            class="shrink-0 px-3 py-1.5 text-sm rounded-lg font-medium transition-colors {{ $browserCache ? 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-300' : 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300' }}">
            {{ $browserCache ? 'On' : 'Off' }}
        </button>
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
