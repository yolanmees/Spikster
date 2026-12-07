<div class="flex items-center justify-between gap-4">
    <div>
        <p class="text-sm font-medium text-zinc-900 dark:text-white">HTTP/3</p>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">Serve this site over HTTP/3 on its secure vhost.</p>
@unless ($quicSupported)
    <p class="text-xs text-amber-600 dark:text-amber-400">nginx has no QUIC support. Install a build with the HTTP/3 module first.</p>
@endunless
    </div>
    <button type="button" wire:click="toggle" wire:loading.attr="disabled"
        class="shrink-0 px-3 py-1.5 text-sm rounded-lg font-medium transition-colors {{ $site->http3 ? 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-300' : 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300' }}">
        {{ $site->http3 ? 'On' : 'Off' }}
    </button>

    @if ($message)
        <p class="w-full text-xs {{ str_starts_with($message, 'Could') ? 'text-red-600' : 'text-green-600' }}">{{ $message }}</p>
    @endif
</div>
