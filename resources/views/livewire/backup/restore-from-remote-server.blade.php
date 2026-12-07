<div class="space-y-5">
    <div>
        <h3 class="text-lg font-semibold text-zinc-900 dark:text-white">Restore from another server</h3>
        <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
            Copy a finished backup of a site on another managed server onto a site on a third server. The archive stays off this panel.
        </p>
    </div>

    @if ($message !== '')
        <div class="rounded-lg border px-3 py-2 text-sm {{ $messageOk ? 'border-green-200 bg-green-50 text-green-800 dark:border-green-800 dark:bg-green-900/20 dark:text-green-300' : 'border-red-200 bg-red-50 text-red-800 dark:border-red-800 dark:bg-red-900/20 dark:text-red-300' }}">
            {{ $message }}
        </div>
    @endif

    <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block text-sm text-zinc-700 dark:text-zinc-300">
                Finished backup on another server
                <select wire:model="backupId" class="mt-1 w-full rounded-lg border-zinc-300 bg-white text-sm dark:border-zinc-700 dark:bg-zinc-800">
                    <option value="">Pick a backup</option>
                    @foreach ($backups as $backup)
                        <option value="{{ $backup['id'] }}">{{ $backup['label'] }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block text-sm text-zinc-700 dark:text-zinc-300">
                Target site on a third server
                <select wire:model="targetSiteId" class="mt-1 w-full rounded-lg border-zinc-300 bg-white text-sm dark:border-zinc-700 dark:bg-zinc-800">
                    <option value="">Pick a site</option>
                    @foreach ($targets as $target)
                        <option value="{{ $target['site_id'] }}">{{ $target['domain'] }} ({{ $target['server_name'] }})</option>
                    @endforeach
                </select>
            </label>
        </div>

        <div class="mt-4 flex flex-wrap gap-4">
            <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                <input type="checkbox" wire:model="restoreFiles" class="h-4 w-4 rounded border-zinc-300 text-red-600">
                Site files
            </label>
            <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                <input type="checkbox" wire:model="restoreDatabase" class="h-4 w-4 rounded border-zinc-300 text-red-600">
                Database
            </label>
        </div>

        <label class="mt-4 block text-sm text-zinc-700 dark:text-zinc-300">
            Backup password, only for an encrypted backup
            <input type="password" wire:model="password" autocomplete="off" class="mt-1 w-full rounded-lg border-zinc-300 bg-white text-sm dark:border-zinc-700 dark:bg-zinc-800">
        </label>

        <div class="mt-4 rounded-lg border border-yellow-200 bg-yellow-50 px-3 py-2 text-sm text-yellow-800 dark:border-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-300">
            The archive streams from the source server to the target server. It is never stored on this panel. The target site is overwritten. Make fresh backups first if you need a way back.
        </div>

        <label class="mt-4 flex items-start gap-2 text-sm text-zinc-700 dark:text-zinc-300">
            <input type="checkbox" wire:model="confirmed" class="mt-0.5 h-4 w-4 rounded border-zinc-300 text-red-600">
            I checked the target site and want to restore this backup now.
        </label>

        <div class="mt-4">
            <x-primary-button wire:click="restoreFromRemoteServer" wire:loading.attr="disabled" wire:target="restoreFromRemoteServer">
                Queue restore
            </x-primary-button>
        </div>
    </div>
</div>
