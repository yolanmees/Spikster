<div class="space-y-3">
    <div class="flex items-center justify-between">
        <p class="text-xs text-zinc-500 dark:text-zinc-400">Pending package updates</p>
        <button wire:click="refresh" type="button"
            class="inline-flex items-center rounded-lg border border-zinc-200 bg-white px-2.5 py-1 text-xs font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200">
            Refresh
        </button>
    </div>

    @if ($error)
        <p class="text-xs text-red-600 dark:text-red-400">{{ $error }}</p>
    @elseif ($loading)
        <p class="text-xs text-zinc-500 dark:text-zinc-400">Loading updates...</p>
    @elseif (count($updates) === 0)
        <p class="text-xs text-zinc-500 dark:text-zinc-400">No pending updates.</p>
    @else
        <p class="text-xs text-zinc-600 dark:text-zinc-300">
            {{ count($updates) }} pending updates@if ($securityCount > 0), {{ $securityCount }} security updates@endif.
        </p>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="text-zinc-500 dark:text-zinc-400">
                    <tr>
                        <th class="py-1.5 pr-3 font-medium">Package</th>
                        <th class="py-1.5 pr-3 font-medium">New version</th>
                        <th class="py-1.5 pr-3 font-medium">Origin</th>
                        <th class="py-1.5 font-medium">Type</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($updates as $update)
                        <tr>
                            <td class="py-2 pr-3 font-medium text-zinc-950 dark:text-white">{{ $update['package'] ?? '' }}</td>
                            <td class="py-2 pr-3 text-zinc-600 dark:text-zinc-300">{{ $update['version'] ?? '' }}</td>
                            <td class="py-2 pr-3 text-zinc-600 dark:text-zinc-300">{{ $update['origin'] ?? '' }}</td>
                            <td class="py-2 text-zinc-600 dark:text-zinc-300">
                                @if ($update['security'] ?? false)
                                    <span class="rounded bg-red-100 px-2 py-0.5 text-red-700 dark:bg-red-900 dark:text-red-200">Security</span>
                                @else
                                    <span class="rounded bg-zinc-100 px-2 py-0.5 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">Update</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
