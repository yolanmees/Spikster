<div class="space-y-5">
    <div>
        <h3 class="text-lg font-semibold text-zinc-900 dark:text-white">Point in time database restore</h3>
        <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
            Pick a moment and the newest database backup made before it is queued. Turn on log replay to reach that exact second. Site files are left alone.
        </p>
    </div>

    @if ($message !== '')
        <div class="rounded-lg border px-3 py-2 text-sm {{ $messageOk ? 'border-green-200 bg-green-50 text-green-800 dark:border-green-800 dark:bg-green-900/20 dark:text-green-300' : 'border-red-200 bg-red-50 text-red-800 dark:border-red-800 dark:bg-red-900/20 dark:text-red-300' }}">
            {{ $message }}
        </div>
    @endif

    <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
        <label class="block text-sm font-medium text-zinc-700 dark:text-zinc-300" for="point-in-time-target">
            Restore the database as it was at
        </label>
        <input id="point-in-time-target" type="datetime-local" step="1" wire:model="targetTime"
            class="mt-1 rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">

        <label class="mt-4 flex items-start gap-2 text-sm text-zinc-700 dark:text-zinc-300">
            <input type="checkbox" wire:model="replayLogs" class="mt-0.5 h-4 w-4 rounded border-zinc-300 text-red-600">
            Replay database logs from the backup to the exact second above. Binary logging must be on for the site database.
        </label>

        <label class="mt-4 block text-sm font-medium text-zinc-700 dark:text-zinc-300" for="point-in-time-password">
            Backup password, only for encrypted backups
        </label>
        <input id="point-in-time-password" type="password" wire:model="password" autocomplete="off"
            class="mt-1 rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">

        <div class="mt-4 rounded-lg border border-yellow-200 bg-yellow-50 px-3 py-2 text-sm text-yellow-800 dark:border-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-300">
            This replaces the current database and cannot be undone. Make a fresh backup first if you need a way back.
        </div>

        <label class="mt-4 flex items-start gap-2 text-sm text-zinc-700 dark:text-zinc-300">
            <input type="checkbox" wire:model="confirmed" class="mt-0.5 h-4 w-4 rounded border-zinc-300 text-red-600">
            I checked the backup below and want to restore its database now.
        </label>

        <div class="mt-4">
            <x-primary-button wire:click="restore" wire:loading.attr="disabled" wire:target="restore">
                Queue database restore
            </x-primary-button>
        </div>
    </div>

    <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-800">
        <table class="table min-w-full">
            <thead class="table-header">
                <tr>
                    <th class="table-header-cell">Backup</th>
                    <th class="table-header-cell">Made at</th>
                    <th class="table-header-cell">Replay to</th>
                    <th class="table-header-cell">Status</th>
                    <th class="table-header-cell">Detail</th>
                </tr>
            </thead>
            <tbody class="table-body">
                <tr class="table-row">
                    <td class="table-cell">{{ $preview['backup_id'] !== '' ? '#' . $preview['backup_id'] : 'None' }}</td>
                    <td class="table-cell">{{ $preview['backup_at'] !== '' ? $preview['backup_at'] : 'None' }}</td>
                    <td class="table-cell">{{ $preview['replay_to'] !== '' ? $preview['replay_to'] : 'None' }}</td>
                    <td class="table-cell">{{ ucfirst($preview['status']) }}</td>
                    <td class="table-cell">{{ $preview['reason'] }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>
