<div class="space-y-3">
    <p class="text-xs text-zinc-500 dark:text-zinc-400">Choose which mail protocols Dovecot offers. IMAP stays on so webmail and mail clients keep working.</p>

    @if($message)
        <p class="rounded-lg px-3 py-2 text-sm {{ $ok ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/20 dark:text-emerald-300' : 'bg-red-50 text-red-700 dark:bg-red-900/20 dark:text-red-300' }}">{{ $message }}</p>
    @endif

    <div class="flex flex-wrap gap-4">
        <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
            <input type="checkbox" wire:model="pop3" class="h-4 w-4 rounded border-zinc-300">
            POP3
        </label>
        <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
            <input type="checkbox" wire:model="smtp" class="h-4 w-4 rounded border-zinc-300">
            SMTP
        </label>
        <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
            <input type="checkbox" wire:model="smtps" class="h-4 w-4 rounded border-zinc-300">
            SMTP submission
        </label>
    </div>

    <button type="button" wire:click="save" wire:loading.attr="disabled" class="rounded-lg bg-purple-700 px-4 py-2 text-sm font-medium text-white hover:bg-purple-800 disabled:opacity-50">Save protocols</button>
</div>
