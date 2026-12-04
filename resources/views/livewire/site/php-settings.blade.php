<div class="space-y-3">
    <div>
        <p class="text-sm font-medium text-zinc-900 dark:text-white">PHP FPM limits</p>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">Leave a field empty to use the PHP default. Values are checked before the pool file is written.</p>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        @foreach ([
            'php_memory_limit' => ['Memory limit', '256M'],
            'php_upload_max_filesize' => ['Upload max size', '64M'],
            'php_post_max_size' => ['Post max size', '64M'],
            'php_max_execution_time' => ['Max execution time', '30'],
            'php_max_input_vars' => ['Max input vars', '3000'],
        ] as $field => $label)
            <div>
                <label class="block mb-1 text-sm font-medium text-zinc-700 dark:text-zinc-300">{{ $label[0] }}</label>
                <input type="text" wire:model="values.{{ $field }}" wire:loading.attr="disabled" autocomplete="off"
                    placeholder="{{ $label[1] }}"
                    class="w-full px-3 py-2 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 text-zinc-950 dark:text-white font-mono text-sm focus:ring-2 focus:ring-purple-700 focus:border-transparent" />
            </div>
        @endforeach
    </div>

    <button type="button" wire:click="save" wire:loading.attr="disabled"
        class="px-3 py-2 text-sm rounded-lg bg-zinc-950 text-white font-medium hover:bg-zinc-800 dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-100 disabled:opacity-50">
        Save PHP settings
    </button>

    @if ($message)
        <p class="text-xs {{ $error ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400' }}">{{ $message }}</p>
    @endif
</div>
