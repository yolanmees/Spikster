<div class="space-y-3">
    <div>
        <p class="text-sm font-medium text-zinc-900 dark:text-white">Nginx upload limit</p>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">Maximum request body size for this site. Leave empty for the nginx default. The PHP upload size is managed in PHP settings.</p>
    </div>

    <div class="flex flex-wrap gap-2">
        @foreach (App\Services\NginxUploadLimitService::PRESETS as $key => $preset)
            <button type="button" wire:click="usePreset('{{ $key }}')"
                class="px-2.5 py-1 text-xs rounded-lg bg-zinc-100 text-zinc-700 hover:bg-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-700">
                {{ $preset === '' ? 'Default' : $preset }}
            </button>
        @endforeach
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <input type="text" wire:model="limit" wire:loading.attr="disabled" autocomplete="off"
            placeholder="256M"
            class="flex-1 min-w-0 px-3 py-2 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 text-zinc-950 dark:text-white font-mono text-sm focus:ring-2 focus:ring-purple-700 focus:border-transparent" />
        <button type="button" wire:click="save" wire:loading.attr="disabled"
            class="shrink-0 px-3 py-2 text-sm rounded-lg bg-zinc-950 text-white font-medium hover:bg-zinc-800 dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-100 disabled:opacity-50">
            Save
        </button>
    </div>

    @if ($site->nginx_upload_limit)
        <p class="text-xs text-zinc-500 dark:text-zinc-400">Current limit: <code class="font-mono">{{ $site->nginx_upload_limit }}</code></p>
    @endif

    @if ($message)
        <p class="text-xs {{ str_starts_with($message, 'Could') || str_starts_with($message, 'Use a size') ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400' }}">{{ $message }}</p>
    @endif
</div>
