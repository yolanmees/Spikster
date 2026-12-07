<div @if($polling) wire:poll.5s @endif>
    <x-flash-messages />

    @if($polling)
        <div class="mb-4 flex items-center gap-2 rounded-lg border border-zinc-200 bg-zinc-100 p-3 text-sm text-zinc-700 dark:border-zinc-800 dark:bg-zinc-800/50 dark:text-zinc-300">
            <svg class="h-4 w-4 shrink-0 animate-spin" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
            </svg>
            <span>Site is being created... this page refreshes automatically.</span>
        </div>
    @endif

    @if (count($selectedSites) > 0)
        <div class="mb-4 flex flex-wrap items-center gap-2 rounded-lg border border-purple-200 bg-purple-50 p-3 dark:border-purple-900 dark:bg-purple-950/30">
            <span class="mr-auto text-sm font-medium text-purple-800 dark:text-purple-200">{{ count($selectedSites) }} selected</span>
            <button type="button" wire:click="bulkSuspend" wire:loading.attr="disabled" wire:target="bulkSuspend"
                class="rounded-lg bg-zinc-900 px-3 py-2 text-xs font-semibold text-white hover:bg-zinc-800 dark:bg-zinc-100 dark:text-zinc-900">
                Suspend
            </button>
            <button type="button" wire:click="bulkReactivate" wire:loading.attr="disabled" wire:target="bulkReactivate"
                class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs font-semibold hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
                Reactivate
            </button>
            <button type="button" wire:click="bulkBackup" wire:loading.attr="disabled" wire:target="bulkBackup"
                class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs font-semibold hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
                Backup
            </button>
            <button type="button" wire:click="bulkRenewSsl" wire:loading.attr="disabled" wire:target="bulkRenewSsl"
                class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs font-semibold hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
                Renew SSL
            </button>
            <input type="text" wire:model="bulkMemoryLimit" placeholder="Memory limit, for example 512M"
                aria-label="PHP memory limit for selected sites"
                class="w-56 rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
            <button type="button" wire:click="bulkApplyPhpSettings" wire:loading.attr="disabled" wire:target="bulkApplyPhpSettings"
                class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs font-semibold hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
                Set memory limit
            </button>
            <input type="text" wire:model="bulkExecutionTime" placeholder="Execution time in seconds"
                aria-label="PHP execution time for selected sites"
                class="w-56 rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
            <button type="button" wire:click="bulkApplyExecutionTime" wire:loading.attr="disabled" wire:target="bulkApplyExecutionTime"
                class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs font-semibold hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
                Set execution time
            </button>
            <input type="text" wire:model="bulkUploadMaxFileSize" placeholder="Upload size, for example 16M"
                aria-label="PHP upload size for selected sites"
                class="w-56 rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
            <button type="button" wire:click="bulkApplyUploadMaxFileSize" wire:loading.attr="disabled" wire:target="bulkApplyUploadMaxFileSize"
                class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs font-semibold hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
                Set upload size
            </button>
            <input type="text" wire:model="bulkPostMaxSize" placeholder="Post size, for example 32M"
                aria-label="PHP post size for selected sites"
                class="w-56 rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
            <button type="button" wire:click="bulkApplyPostMaxSize" wire:loading.attr="disabled" wire:target="bulkApplyPostMaxSize"
                class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs font-semibold hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
                Set post size
            </button>
            <input type="text" wire:model="bulkMaxInputVars" placeholder="Input vars, for example 2000"
                aria-label="PHP input var limit for selected sites"
                class="w-56 rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
            <button type="button" wire:click="bulkApplyMaxInputVars" wire:loading.attr="disabled" wire:target="bulkApplyMaxInputVars"
                class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs font-semibold hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
                Set input vars
            </button>
            <select wire:model="bulkPhpVersion" aria-label="PHP version for selected sites"
                class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
                <option value="">PHP version...</option>
                @foreach(config('spikster.phpvers', []) as $version)
                    <option value="{{ $version }}">PHP {{ $version }}</option>
                @endforeach
            </select>
            <button type="button" wire:click="bulkApplyPhpVersion" wire:loading.attr="disabled" wire:target="bulkApplyPhpVersion"
                class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs font-semibold hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
                Set PHP version
            </button>
            <button type="button" wire:click="bulkRestartPhpFpm" wire:loading.attr="disabled" wire:target="bulkRestartPhpFpm"
                class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs font-semibold hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
                Restart PHP FPM
            </button>
            <select wire:model="bulkOpcache" aria-label="OPcache state for selected sites"
                class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
                <option value="">OPcache state...</option>
                <option value="1">Turn OPcache on</option>
                <option value="0">Turn OPcache off</option>
            </select>
            <button type="button" wire:click="bulkApplyOpcache" wire:loading.attr="disabled" wire:target="bulkApplyOpcache"
                class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs font-semibold hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
                Set OPcache
            </button>
            <select wire:model="bulkPageCacheTtl" aria-label="Page cache TTL for selected sites"
                class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
                <option value="">Page cache TTL...</option>
                <option value="0">Turn page cache off</option>
                <option value="60">1 minute</option>
                <option value="300">5 minutes</option>
                <option value="3600">1 hour</option>
                <option value="86400">1 day</option>
            </select>
            <button type="button" wire:click="bulkApplyPageCache" wire:loading.attr="disabled" wire:target="bulkApplyPageCache"
                class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs font-semibold hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
                Set page cache
            </button>
            <select wire:model="bulkQueueWorker" aria-label="Queue worker state for selected sites"
                class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
                <option value="">Queue workers...</option>
                <option value="start">Start workers</option>
                <option value="stop">Stop workers</option>
            </select>
            <button type="button" wire:click="bulkApplyQueueWorkers" wire:loading.attr="disabled" wire:target="bulkApplyQueueWorkers"
                class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs font-semibold hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
                Set queue workers
            </button>
            <select wire:model="bulkMaintenance" aria-label="Maintenance state for selected sites"
                class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
                <option value="">Maintenance state...</option>
                <option value="on">Turn maintenance on</option>
                <option value="off">Turn maintenance off</option>
            </select>
            <button type="button" wire:click="bulkApplyMaintenance" wire:loading.attr="disabled" wire:target="bulkApplyMaintenance"
                class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs font-semibold hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
                Set maintenance
            </button>
            <select wire:model="bulkHttpsRedirect" aria-label="HTTPS redirect state for selected sites"
                class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
                <option value="">HTTPS redirect state...</option>
                <option value="on">Turn HTTPS redirect on</option>
                <option value="off">Turn HTTPS redirect off</option>
            </select>
            <button type="button" wire:click="bulkApplyHttpsRedirect" wire:loading.attr="disabled" wire:target="bulkApplyHttpsRedirect"
                class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs font-semibold hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
                Set HTTPS redirect
            </button>
            <textarea wire:model="bulkWafIps" placeholder="Blocked IPs, one per line" rows="2"
                aria-label="Blocked IPs for selected sites"
                class="w-56 rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100"></textarea>
            <button type="button" wire:click="bulkApplyWafFilter" wire:loading.attr="disabled" wire:target="bulkApplyWafFilter"
                class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs font-semibold hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
                Set request filter
            </button>
            <button type="button" wire:click="bulkClearWafFilter" wire:loading.attr="disabled" wire:target="bulkClearWafFilter"
                class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-xs font-semibold hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
                Clear request filter
            </button>
            <button type="button" wire:click="clearSelection"
                class="rounded-lg px-3 py-2 text-xs font-medium text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800">
                Clear
            </button>
        </div>
    @endif

    <!-- Search and Filters -->
    <div class="mb-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="sm:col-span-2">
            <x-search-input model="search" placeholder="Search by domain or username..." />
        </div>
        <x-select model="filterPhp">
            <option value="">All PHP versions</option>
            <option value="7.4">PHP 7.4</option>
            <option value="8.0">PHP 8.0</option>
            <option value="8.1">PHP 8.1</option>
            <option value="8.2">PHP 8.2</option>
            <option value="8.3">PHP 8.3</option>
        </x-select>
    </div>

    <div class="overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-800 shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-800">
                <thead class="bg-zinc-50 text-left text-xs font-medium uppercase text-zinc-500 dark:bg-zinc-950 dark:text-zinc-400">
                    <tr>
                        @php($pageIds = $sites->getCollection()->filter(fn ($site) => ! $site->isPanel())->pluck('site_id')->map(fn ($id) => (string) $id)->all())
                        <th class="px-5 py-3">
                            <input type="checkbox" wire:click="toggleSelectAll"
                                @checked(count($pageIds) > 0 && count(array_intersect($pageIds, array_map('strval', $selectedSites))) === count($pageIds))
                                aria-label="Select all sites on this page"
                                class="h-4 w-4 rounded border-zinc-300 text-purple-700 focus:ring-purple-700 dark:border-zinc-700 dark:bg-zinc-800">
                        </th>
                        <th class="px-5 py-3">
                            <x-sort-button field="domain" label="Domain" :sort-field="$sortField" :sort-direction="$sortDirection" />
                        </th>
                        <th class="hidden px-5 py-3 lg:table-cell">Username</th>
                        <th class="hidden px-5 py-3 lg:table-cell">
                            <x-sort-button field="php" label="PHP" :sort-field="$sortField" :sort-direction="$sortDirection" />
                        </th>
                        <th class="hidden px-5 py-3 lg:table-cell">Repository</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 bg-white dark:divide-zinc-800 dark:bg-zinc-900">
                    @forelse ($sites as $site)
                        <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-800/50 transition-colors">
                            <td class="px-5 py-4">
                                <input type="checkbox" wire:model="selectedSites" value="{{ $site->site_id }}"
                                    @disabled($site->isPanel())
                                    aria-label="Select {{ $site->display_domain }}"
                                    class="h-4 w-4 rounded border-zinc-300 text-purple-700 focus:ring-purple-700 dark:border-zinc-700 dark:bg-zinc-800">
                            </td>
                            <td class="whitespace-nowrap px-5 py-4">
                                <div class="flex items-center gap-3">
                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-purple-100 dark:bg-purple-700/15 text-purple-700 dark:text-purple-300 text-xs font-bold">
                                        {{ strtoupper(substr($site->display_domain, 0, 1)) }}
                                    </span>
                                    <div>
                                        <p class="font-medium text-zinc-900 dark:text-zinc-100" title="{{ $site->domain }}">{{ $site->display_domain }}</p>
                                        @if ($site->isPanel())
                                            <span class="mt-0.5 inline-flex items-center rounded-full bg-purple-100 px-2 py-0.5 text-xs font-medium text-purple-700 dark:bg-purple-700/15 dark:text-purple-300">Panel</span>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td class="hidden whitespace-nowrap px-5 py-4 text-zinc-600 dark:text-zinc-300 lg:table-cell">
                                <span class="font-mono text-xs">{{ $site->username }}</span>
                            </td>
                            <td class="hidden whitespace-nowrap px-5 py-4 lg:table-cell">
                                <span class="rounded-full bg-purple-100 px-2.5 py-1 text-xs font-medium text-purple-700 dark:bg-purple-700/15 dark:text-purple-300">PHP {{ $site->php }}</span>
                            </td>
                            <td class="hidden whitespace-nowrap px-5 py-4 lg:table-cell">
                                @if ($site->hasRepository())
                                    <span class="inline-flex items-center gap-1.5 text-xs text-emerald-700 dark:text-emerald-400">
                                        <i data-lucide="git-branch" class="h-3.5 w-3.5"></i>
                                        Git
                                    </span>
                                @else
                                    <span class="text-xs text-zinc-400 dark:text-zinc-500">No repo</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-5 py-4 text-right">
                                <div class="flex items-center justify-end gap-2">
                                    <a href="{{ route('site.edit', $site->site_id) }}"
                                        class="inline-flex items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs font-medium hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:bg-zinc-800 transition-colors">
                                        <i data-lucide="settings-2" class="h-3.5 w-3.5"></i>
                                        Manage
                                    </a>
                                    <div class="relative" x-data="{ open: false }">
                                        <button @click="open = !open"
                                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-zinc-200 bg-white hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:bg-zinc-800 transition-colors"
                                            aria-label="More options">
                                            <i data-lucide="more-horizontal" class="h-4 w-4 text-zinc-500"></i>
                                        </button>
                                        <div x-show="open"
                                             x-cloak
                                             @click.outside="open = false"
                                             class="absolute right-0 z-20 mt-1 w-48 rounded-lg border border-zinc-200 bg-white py-1 shadow-lg dark:border-zinc-700 dark:bg-zinc-900">
                                            <a href="{{ route('site.edit', $site->site_id) }}"
                                                class="flex items-center gap-2 px-3 py-2 text-sm hover:bg-zinc-50 dark:hover:bg-zinc-800 transition-colors">
                                                <i data-lucide="pencil" class="h-4 w-4 text-zinc-400"></i>
                                                Edit
                                            </a>
                                            @if (!$site->isPanel())
                                                <button
                                                    wire:click="startClone('{{ $site->site_id }}')"
                                                    wire:loading.attr="disabled"
                                                    wire:target="startClone('{{ $site->site_id }}')"
                                                    @click="open = false"
                                                    type="button"
                                                    class="flex w-full items-center gap-2 px-3 py-2 text-sm hover:bg-zinc-50 dark:hover:bg-zinc-800 transition-colors">
                                                    <i data-lucide="copy" class="h-4 w-4 text-zinc-400"></i>
                                                    Clone
                                                </button>
                                                <div class="my-1 h-px bg-zinc-100 dark:bg-zinc-800"></div>
                                                <button
                                                    wire:click="confirmDelete('{{ $site->site_id }}')"
                                                    wire:loading.attr="disabled"
                                                    wire:target="confirmDelete('{{ $site->site_id }}')"
                                                    @click="open = false"
                                                    type="button"
                                                    class="flex w-full items-center gap-2 px-3 py-2 text-sm text-red-600 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-900/10 transition-colors">
                                                    <i data-lucide="trash-2" class="h-4 w-4"></i>
                                                    <span wire:loading.remove wire:target="confirmDelete('{{ $site->site_id }}')">Delete</span>
                                                    <span wire:loading wire:target="confirmDelete('{{ $site->site_id }}')"><x-wire-spinner size="sm" /></span>
                                                </button>
                                            @else
                                                <div class="px-3 py-2 text-xs text-zinc-400 dark:text-zinc-500">Panel — cannot be deleted</div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <x-empty-state icon="globe" :title="$search || $filterPhp ? 'No sites found' : 'No sites yet'" :message="$search || $filterPhp ? 'No sites found with current filters.' : 'Start by adding a new site.'" />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($sites->hasPages())
            <div class="border-t border-zinc-200 px-5 py-4 dark:border-zinc-800">
                {{ $sites->links() }}
            </div>
        @endif
    </div>

    <x-delete-confirm-modal
        :show="$confirmingDeletion"
        title="Delete Site"
        message="Are you sure you want to delete this site? This action cannot be undone. All files, databases and configurations will be removed."
        confirm-action="delete"
        cancel-action="cancelDelete"
    />

    @if($showCloneModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="w-full max-w-md rounded-xl border border-zinc-200 bg-white p-5 shadow-xl dark:border-zinc-700 dark:bg-zinc-900">
                <h2 class="text-lg font-semibold text-zinc-900 dark:text-zinc-100">Clone site</h2>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Files and database are copied into a new site on the same server.</p>

                <div class="mt-4 space-y-3">
                    <div>
                        <label for="clone-domain" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">New domain</label>
                        <input id="clone-domain" type="text" wire:model="cloneDomain" placeholder="copy.example.com"
                            class="mt-1 w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100">
                        @error('cloneDomain') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label for="clone-php" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">PHP version</label>
                        <select id="clone-php" wire:model="clonePhp"
                            class="mt-1 w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100">
                            @foreach(config('spikster.phpvers') as $version)
                                <option value="{{ $version }}">PHP {{ $version }}</option>
                            @endforeach
                        </select>
                        @error('clonePhp') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                    </div>
                </div>

                <div class="mt-5 flex justify-end gap-2">
                    <button wire:click="cancelClone" type="button"
                        class="rounded-lg border border-zinc-200 px-3 py-2 text-sm hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800">Cancel</button>
                    <button wire:click="cloneSite" wire:loading.attr="disabled" wire:target="cloneSite" type="button"
                        class="rounded-lg bg-zinc-900 px-3 py-2 text-sm font-medium text-white hover:bg-zinc-800 dark:bg-zinc-100 dark:text-zinc-900 dark:hover:bg-zinc-200">
                        <span wire:loading.remove wire:target="cloneSite">Clone site</span>
                        <span wire:loading wire:target="cloneSite">Cloning...</span>
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
