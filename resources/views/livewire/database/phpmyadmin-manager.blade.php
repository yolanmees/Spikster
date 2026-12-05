<div>
    <x-section-header title="phpMyAdmin" subtitle="Install phpMyAdmin on {{ $site->server?->name ?? 'this server' }}">
        <x-slot name="actions">
            @can('installPhpMyAdmin', $site)
                <x-primary-button wire:click="installPhpMyAdmin" wire:loading.attr="disabled" wire:target="installPhpMyAdmin">
                    {{ $isInstalling ? 'Queueing...' : 'Install phpMyAdmin' }}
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
        <x-badge color="blue" text="/pma" />
        <span class="text-zinc-500 dark:text-zinc-400">
            The install runs in the background. Auto login needs signon auth in phpMyAdmin.
        </span>
    </div>
</div>
