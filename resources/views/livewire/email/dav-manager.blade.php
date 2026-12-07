<div>
    <x-flash-messages />

    <x-section-header title="Calendar and contacts" subtitle="Use CalDAV and CardDAV with your mailbox on {{ $site->domain }}">
        <x-slot name="actions">
            @can('installRoundcube', $site)
                <x-primary-button wire:click="installDav" wire:loading.attr="disabled" wire:target="installDav">
                    {{ $isInstalling ? 'Queueing...' : 'Enable calendar and contacts' }}
                </x-primary-button>
                <x-secondary-button wire:click="provisionDav" wire:loading.attr="disabled" wire:target="provisionDav">
                    {{ $isProvisioning ? 'Queueing...' : 'Create default folders' }}
                </x-secondary-button>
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

    <div class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
        <div>
            <div class="font-medium text-zinc-700 dark:text-zinc-200">CalDAV discovery URL</div>
            <code class="block break-all text-zinc-500 dark:text-zinc-400">{{ $discovery['caldav_url'] }}</code>
        </div>
        <div>
            <div class="font-medium text-zinc-700 dark:text-zinc-200">CardDAV discovery URL</div>
            <code class="block break-all text-zinc-500 dark:text-zinc-400">{{ $discovery['carddav_url'] }}</code>
        </div>
        <div>
            <div class="font-medium text-zinc-700 dark:text-zinc-200">Calendar endpoint</div>
            <code class="block break-all text-zinc-500 dark:text-zinc-400">{{ $discovery['caldav_endpoint'] }}</code>
        </div>
        <div>
            <div class="font-medium text-zinc-700 dark:text-zinc-200">Contacts endpoint</div>
            <code class="block break-all text-zinc-500 dark:text-zinc-400">{{ $discovery['carddav_endpoint'] }}</code>
        </div>
    </div>
</div>
