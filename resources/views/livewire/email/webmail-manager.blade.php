<div>
    <x-flash-messages />

    <x-section-header title="Webmail on your domain" subtitle="Install Roundcube and open webmail on {{ $site->domain }}/webmail">
        <x-slot name="actions">
            @can('installRoundcube', $site)
                <x-primary-button wire:click="installWebmail" wire:loading.attr="disabled" wire:target="installWebmail">
                    {{ $isInstalling ? 'Queueing...' : 'Install Roundcube' }}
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
        <x-badge color="blue" text="https://{{ $site->domain }}/webmail" />
        <span class="text-zinc-500 dark:text-zinc-400">
            The install runs in the background. Open the URL when it finishes.
        </span>
    </div>
</div>
