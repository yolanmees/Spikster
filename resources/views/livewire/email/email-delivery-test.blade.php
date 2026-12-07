<div class="space-y-3">
    <p class="text-xs text-zinc-500 dark:text-zinc-400">
        Send a test message for {{ $site->domain }} to check outgoing mail delivery.
    </p>

    <div class="flex items-center gap-2">
        <input type="email" wire:model="recipient" placeholder="you@example.com"
            class="min-w-0 flex-1 rounded-lg border border-zinc-300 bg-white px-3 py-1.5 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-950 dark:text-white focus:ring-2 focus:ring-zinc-500" />
        <button type="button" wire:click="sendTestEmail" wire:loading.attr="disabled"
            class="shrink-0 rounded-lg bg-zinc-950 px-3 py-1.5 text-sm font-medium text-white hover:bg-zinc-800 dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-100 disabled:opacity-50">
            <span wire:loading.remove wire:target="sendTestEmail">Send test email</span>
            <span wire:loading wire:target="sendTestEmail">Sending...</span>
        </button>
    </div>

    @error('recipient')
        <p class="text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
    @enderror

    @if ($message)
        <p class="text-xs {{ $error ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400' }}">{{ $message }}</p>
    @endif
</div>
