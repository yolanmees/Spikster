<div>
    <p class="text-sm text-zinc-600 dark:text-zinc-400">
        Choose which mail clients can connect to this server. The change is queued and applied by the daemon.
    </p>

    @if ($message !== '')
        <x-alert :type="$error ? 'error' : 'success'" class="mt-3">
            {{ $message }}
        </x-alert>
    @endif

    <div class="mt-4 space-y-2 text-sm text-zinc-700 dark:text-zinc-200">
        <label class="flex items-center gap-2">
            <input type="checkbox" wire:model="imap" class="rounded border-zinc-300 dark:border-zinc-600">
            IMAP mailbox access, ports 143 and 993
        </label>
        <label class="flex items-center gap-2">
            <input type="checkbox" wire:model="pop3" class="rounded border-zinc-300 dark:border-zinc-600">
            POP3 mailbox access, ports 110 and 995
        </label>
        <label class="flex items-center gap-2">
            <input type="checkbox" wire:model="smtp" class="rounded border-zinc-300 dark:border-zinc-600">
            SMTP login for mail clients, ports 587 and 465
        </label>
    </div>

    <div class="mt-4">
        <x-primary-button wire:click="save" wire:loading.attr="disabled" wire:target="save">
            Save mail protocols
        </x-primary-button>
    </div>
</div>
