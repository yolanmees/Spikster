@props(['package', 'installedAliases' => []])

<article class="rounded-lg border border-zinc-200 bg-white {{ ($density ?? 'comfortable') === 'compact' ? 'p-2' : 'p-4' }} shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
    <div class="flex items-start justify-between gap-3">
        <div>
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white"><a href="{{ route('modules.store.show', $package->slug ?? $package->package_name) }}" class="hover:underline">{{ $package->display_name }}</a></h3>
            <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">{{ $package->package_name }} · v{{ $package->version }}</p>
        </div>
        @if(in_array($package->package_name, $installedAliases, true))
            <span class="rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-700 dark:bg-green-700/20 dark:text-green-300">Installed</span>
        @endif
    </div>

    <p class="mt-3 text-sm text-zinc-600 dark:text-zinc-400">{{ $package->description }}</p>

    <div class="mt-4 flex flex-wrap items-center gap-2 text-xs">
        <span class="rounded-full bg-purple-100 px-2 py-0.5 font-medium text-purple-700 dark:bg-purple-700/20 dark:text-purple-300">{{ ucfirst($package->license_type) }}</span>
        <span class="text-zinc-500 dark:text-zinc-400">
            {{ $package->isFree() ? 'Free' : '€'.$package->price }}
        </span>
        <span class="text-zinc-500 dark:text-zinc-400">{{ $package->downloads }} downloads</span>
        @if($package->rating_count > 0)
            <span class="text-zinc-500 dark:text-zinc-400">{{ $package->rating }} ({{ $package->rating_count }})</span>
        @endif
        @if($package->is_verified)
            <span class="text-zinc-500 dark:text-zinc-400">Verified</span>
        @endif
        @if(!empty($package->compatibility['auto_updates']) || !empty($package->compatibility['auto_update']))
            <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">Auto updates</span>
        @endif
        @if(!empty($package->compatibility['auto_backups']) || !empty($package->compatibility['auto_backup']) || !empty($package->compatibility['backups']))
            <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">Auto backups</span>
        @endif
        @if(!empty($package->compatibility['staging']) || !empty($package->compatibility['staging_support']))
            <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">Staging</span>
        @endif
        @php $installMethod = $package->compatibility['install_method'] ?? $package->compatibility['installMethod'] ?? $package->compatibility['installation_method'] ?? null; @endphp
        @if(is_array($installMethod))
            @foreach($installMethod as $method)
                <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">{{ ucfirst(str_replace('-', ' ', (string) $method)) }}</span>
            @endforeach
        @elseif(!empty($installMethod))
            <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">{{ ucfirst(str_replace('-', ' ', (string) $installMethod)) }}</span>
        @endif
        @php $maintenanceStatus = $package->compatibility['maintenance_status'] ?? $package->compatibility['maintenance'] ?? $package->compatibility['support_status'] ?? null; @endphp
        @if(is_array($maintenanceStatus))
            @foreach($maintenanceStatus as $status)
                <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">{{ ucfirst(str_replace('-', ' ', (string) $status)) }}</span>
            @endforeach
        @elseif(!empty($maintenanceStatus))
            <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">{{ ucfirst(str_replace('-', ' ', (string) $maintenanceStatus)) }}</span>
        @endif
        @php $integrations = $package->compatibility['integrations'] ?? $package->compatibility['integration'] ?? null; @endphp
        @if(is_array($integrations))
            @foreach($integrations as $integration)
                <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">{{ ucfirst(str_replace('-', ' ', (string) $integration)) }}</span>
            @endforeach
        @elseif(!empty($integrations))
            <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">{{ ucfirst(str_replace('-', ' ', (string) $integrations)) }}</span>
        @endif
        @php $dataLocation = $package->compatibility['data_location'] ?? $package->compatibility['location'] ?? $package->compatibility['region'] ?? $package->compatibility['hosting_location'] ?? null; @endphp
        @if(is_array($dataLocation))
            @foreach($dataLocation as $location)
                <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">{{ strtoupper((string) $location) }}</span>
            @endforeach
        @elseif(!empty($dataLocation))
            <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">{{ strtoupper((string) $dataLocation) }}</span>
        @endif
    </div>

    <div class="mt-4 flex items-center gap-3 text-sm">
        @if($package->repository_url)
            <a href="{{ $package->repository_url }}" target="_blank" rel="noopener" class="font-medium text-purple-700 hover:underline dark:text-purple-300">Source</a>
        @endif
        @if($package->documentation_url)
            <a href="{{ $package->documentation_url }}" target="_blank" rel="noopener" class="font-medium text-purple-700 hover:underline dark:text-purple-300">Docs</a>
        @endif
    </div>

    <div class="mt-4 border-t border-zinc-100 pt-3 dark:border-zinc-800">
        <button type="button" wire:click="checkCompatibility('{{ $package->package_name }}')" class="text-xs font-medium text-purple-700 hover:underline dark:text-purple-300">Check compatibility</button>
        @if(($compatibilityPackage ?? '') === $package->package_name && is_array($compatibilityResult ?? null))
            <div class="mt-2 rounded-md bg-zinc-50 p-2 text-xs dark:bg-zinc-800/60">
                <p class="font-medium {{ ($compatibilityResult['compatible'] ?? false) ? 'text-green-700 dark:text-green-300' : 'text-red-700 dark:text-red-300' }}">
                    {{ ($compatibilityResult['compatible'] ?? false) ? 'Compatible' : 'Not compatible' }}
                </p>
                <ul class="mt-1 space-y-1">
                    @foreach(($compatibilityResult['checks'] ?? []) as $name => $check)
                        <li class="{{ ($check['ok'] ?? false) ? 'text-green-700 dark:text-green-300' : 'text-red-700 dark:text-red-300' }}">
                            {{ ucfirst(str_replace('_', ' ', $name)) }}: {{ $check['message'] ?? '' }}
                        </li>
                    @endforeach
                </ul>
                <button type="button" wire:click="clearCompatibility" class="mt-2 text-xs text-zinc-500 hover:underline">Hide</button>
            </div>
        @endif
    </div>


    <div class="mt-4 border-t border-zinc-100 pt-3 dark:border-zinc-800">
        <button type="button" wire:click="checkConflicts('{{ $package->package_name }}')" class="text-xs font-medium text-purple-700 hover:underline dark:text-purple-300">Check conflicts</button>
        @if(($conflictPackage ?? '') === $package->package_name && is_array($conflictResult ?? null))
            <div class="mt-2 rounded-md bg-zinc-50 p-2 text-xs dark:bg-zinc-800/60">
                <p class="font-medium {{ ($conflictResult['has_conflicts'] ?? false) ? 'text-red-700 dark:text-red-300' : 'text-green-700 dark:text-green-300' }}">
                    {{ ($conflictResult['has_conflicts'] ?? false) ? 'Conflicts found' : 'No conflicts' }}
                </p>
                @if(!empty($conflictResult['conflicts']))
                    <ul class="mt-1 space-y-1">
                        @foreach($conflictResult['conflicts'] as $conflict)
                            <li class="text-red-700 dark:text-red-300">{{ $conflict['message'] ?? '' }}</li>
                        @endforeach
                    </ul>
                @endif
                <button type="button" wire:click="clearConflicts" class="mt-2 text-xs text-zinc-500 hover:underline">Hide</button>
            </div>
        @endif
    </div>

</article>
