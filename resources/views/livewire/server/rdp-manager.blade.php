<div>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-sm font-medium text-zinc-900 dark:text-white">xrdp package</p>
            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                The install runs in the background. Open port 3389 in your firewall to connect.
            </p>
        </div>
        @can('update', $server)
            <x-primary-button wire:click="installRdp" wire:loading.attr="disabled" wire:target="installRdp">
                {{ $isInstalling ? 'Queueing...' : 'Install RDP' }}
            </x-primary-button>
        @endcan
    </div>

    @if ($message !== '')
        <x-alert :type="$error ? 'error' : 'success'" class="mt-3">
            {{ $message }}
        </x-alert>
    @endif
</div>
