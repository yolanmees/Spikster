<div class="flex items-center justify-between gap-4">
    <div>
        <p class="text-sm font-medium text-zinc-900 dark:text-white">HTTP/2</p>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">Serve this site over HTTP/2 on its secure vhost. Turn it off when an app or proxy needs plain HTTP/1.1.</p>
    </div>
    <button type="button" wire:click="toggle" wire:loading.attr="disabled"
        class="shrink-0 px-3 py-1.5 text-sm rounded-lg font-medium transition-colors {{ $site->http2 ? 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-300' : 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300' }}">
        {{ $site->http2 ? 'On' : 'Off' }}
    </button>

    @if ($message)
        <p class="w-full text-xs {{ str_starts_with($message, 'Could') ? 'text-red-600' : 'text-green-600' }}">{{ $message }}</p>
    @endif
</div>
