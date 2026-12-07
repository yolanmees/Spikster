<div class="space-y-5">
    <div>
        <h3 class="text-lg font-semibold text-zinc-900 dark:text-white">Restore all sites</h3>
        <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
            Queue a restore of the newest finished backup for every site you can manage. Sites without a usable backup are skipped.
        </p>
    </div>

    @if ($message !== '')
        <div class="rounded-lg border px-3 py-2 text-sm {{ $messageOk ? 'border-green-200 bg-green-50 text-green-800 dark:border-green-800 dark:bg-green-900/20 dark:text-green-300' : 'border-red-200 bg-red-50 text-red-800 dark:border-red-800 dark:bg-red-900/20 dark:text-red-300' }}">
            {{ $message }}
        </div>
    @endif

    <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
        <div class="flex flex-wrap gap-4">
            <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                <input type="checkbox" wire:model="restoreFiles" class="h-4 w-4 rounded border-zinc-300 text-red-600">
                Site files
            </label>
            <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                <input type="checkbox" wire:model="restoreDatabase" class="h-4 w-4 rounded border-zinc-300 text-red-600">
                Database
            </label>
        </div>

        <div class="mt-4 rounded-lg border border-yellow-200 bg-yellow-50 px-3 py-2 text-sm text-yellow-800 dark:border-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-300">
            This overwrites current site data and cannot be undone. Make fresh backups first if you need a way back.
        </div>

        <label class="mt-4 flex items-start gap-2 text-sm text-zinc-700 dark:text-zinc-300">
            <input type="checkbox" wire:model="confirmed" class="mt-0.5 h-4 w-4 rounded border-zinc-300 text-red-600">
            I checked the list below and want to restore these sites now.
        </label>

        <div class="mt-4">
            <x-primary-button wire:click="restoreAll" wire:loading.attr="disabled" wire:target="restoreAll">
                Queue restores
            </x-primary-button>
        </div>
    </div>

    <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-800">
        <table class="table min-w-full">
            <thead class="table-header">
                <tr>
                    <th class="table-header-cell">Site</th>
                    <th class="table-header-cell">Backup</th>
                    <th class="table-header-cell">Status</th>
                    <th class="table-header-cell">Detail</th>
                </tr>
            </thead>
            <tbody class="table-body">
                @forelse ($results !== [] ? $results : $preview as $row)
                    <tr class="table-row">
                        <td class="table-cell">{{ $row['domain'] }}</td>
                        <td class="table-cell">{{ $row['backup_id'] !== '' ? '#' . $row['backup_id'] : 'None' }}</td>
                        <td class="table-cell">{{ ucfirst($row['status']) }}</td>
                        <td class="table-cell">{{ $row['reason'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="table-cell text-sm text-zinc-500 dark:text-zinc-400">
                            No sites you can manage with backups were found.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
