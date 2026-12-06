<div>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-sm font-medium text-zinc-900 dark:text-white">xrdp package</p>
            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                The install runs in the background. Open port 3389 in the firewall to connect.
            </p>
        </div>
        @can('update', $server)
            <x-primary-button wire:click="installRdp" wire:loading.attr="disabled" wire:target="installRdp">
                {{ $isInstalling ? 'Queueing...' : 'Install RDP' }}
            </x-primary-button>
        @endcan
    </div>

    <div class="mt-3 border-t border-zinc-200 pt-3 dark:border-zinc-700">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-sm font-medium text-zinc-900 dark:text-white">Firewall port 3389</p>
                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                    Open the RDP port on the server that hosts one of your sites.
                </p>
            </div>
            @can('update', $server)
                @if ($server->sites()->count() === 1)
                    @php($rdpSite = $server->sites()->first())
                    <x-secondary-button
                        wire:click="openFirewall('{{ $rdpSite->site_id }}')"
                        wire:loading.attr="disabled"
                        wire:target="openFirewall"
                    >
                        {{ $isOpeningFirewall ? 'Opening...' : 'Open port 3389' }}
                    </x-secondary-button>
                @endif
            @endcan
        </div>
        @can('update', $server)
            @if ($server->sites()->count() > 1)
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach ($server->sites as $site)
                        @can('update', $site)
                            <x-secondary-button
                                wire:click="openFirewall('{{ $site->site_id }}')"
                                wire:loading.attr="disabled"
                                wire:target="openFirewall"
                            >
                                {{ $site->domain }}
                            </x-secondary-button>
                        @endcan
                    @endforeach
                </div>
            @endif
        @endcan
    </div>

    @if ($message !== '')
        <x-alert :type="$error ? 'error' : 'success'" class="mt-3">
            {{ $message }}
        </x-alert>
    @endif
</div>
