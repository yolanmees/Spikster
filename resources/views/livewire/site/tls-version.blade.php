<div class="flex flex-wrap items-center justify-between gap-3">
    <div>
        <p class="text-sm font-medium text-zinc-900 dark:text-white">Minimum TLS version</p>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">Set the oldest TLS version browsers may use for this site. Needs a valid certificate.</p>
    </div>
    <div class="flex items-center gap-1.5">
        @foreach (['' => 'Default', '1.2' => 'TLS 1.2', '1.3' => 'TLS 1.3'] as $value => $label)
            <button type="button" wire:click="set('{{ $value }}')" wire:loading.attr="disabled"
                class="px-3 py-1.5 text-sm rounded-lg font-medium transition-colors {{ ($site->min_tls_version ?? '') === $value ? 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-300' : 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    @if ($message)
        <p class="w-full text-xs {{ str_starts_with($message, 'Could') || str_starts_with($message, 'Unsupported') ? 'text-red-600' : 'text-green-600' }}">{{ $message }}</p>
    @endif
</div>
