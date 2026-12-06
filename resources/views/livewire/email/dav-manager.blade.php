<div>
    <x-flash-messages />

    <x-section-header title="Calendar and contacts" subtitle="Use CalDAV and CardDAV with your mailbox on {{ $site->domain }}">
        <x-slot name="actions">
            @can('installRoundcube', $site)
                <x-primary-button wire:click="installDav" wire:loading.attr="disabled" wire:target="installDav">
                    {{ $isInstalling ? 'Queueing...' : 'Enable calendar and contacts' }}
                </x-primary-button>
            @endcan
        </x-slot>
    </x-section-header>

    @if ($message !== '')
        <x-alert :type="$error ? 'error' : 'success'">
            {{ $message }}
        </x-alert>
    @endif

    <div class="mt-4 flex flex-wrap items-center gap-3 text-sm">
        <x-badge color="blue" text="CalDAV and CardDAV" />
        <span class="text-zinc-500 dark:text-zinc-400">
            The setup runs in the background. Use your full email address and panel mailbox password in your client.
        </span>
    </div>
</div>
