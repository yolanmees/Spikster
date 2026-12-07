<div class="space-y-4">
    <x-flash-messages />

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h3 class="text-base font-semibold text-zinc-900 dark:text-white">Running Processes</h3>
            <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                Read only list from the server. Sending a signal needs care.
            </p>
        </div>
        <button type="button" wire:click="refresh" wire:loading.attr="disabled"
            class="px-3 py-1.5 text-sm bg-zinc-100 hover:bg-zinc-200 dark:bg-zinc-800 dark:hover:bg-zinc-700 rounded-lg transition-colors">
            Refresh
        </button>
    </div>

    <div class="flex flex-wrap items-end gap-3">
        <div>
            <label for="process-sort" class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Sort by</label>
            <select id="process-sort" wire:model="sort" wire:change="refresh"
                class="mt-1 rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                @foreach (['cpu' => 'CPU', 'memory' => 'Memory', 'pid' => 'PID', 'user' => 'User', 'time' => 'CPU time', 'command' => 'Command'] as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="process-direction" class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Direction</label>
            <select id="process-direction" wire:model="direction" wire:change="refresh"
                class="mt-1 rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                <option value="desc">High to low</option>
                <option value="asc">Low to high</option>
            </select>
        </div>
    </div>

    @if ($loading)
        <div class="p-8 text-center text-zinc-500 dark:text-zinc-400">
            <p>Loading processes...</p>
        </div>
    @elseif ($error !== null)
        <div class="p-4 rounded-lg border border-red-200 bg-red-50 text-sm text-red-700 dark:border-red-800 dark:bg-red-900/20 dark:text-red-300">
            {{ $error }}
        </div>
    @elseif ($processes === [])
        <div class="p-8 text-center text-zinc-500 dark:text-zinc-400">
            <p>No processes found or daemon not reachable.</p>
        </div>
    @else
        <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ count($processes) }} processes shown.</p>
        <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-800">
            <table class="min-w-full divide-y divide-zinc-200 dark:divide-zinc-800">
                <thead class="bg-zinc-50 dark:bg-zinc-900">
                    <tr>
                        <th class="px-3 py-2 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">PID</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">User</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">CPU</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">Memory</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">Time</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">Command</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                    @foreach ($processes as $process)
                        <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                            <td class="whitespace-nowrap px-3 py-2 font-mono text-xs text-zinc-900 dark:text-white">{{ $process['pid'] }}</td>
                            <td class="whitespace-nowrap px-3 py-2 text-xs text-zinc-700 dark:text-zinc-300">{{ $process['user'] }}</td>
                            <td class="whitespace-nowrap px-3 py-2 text-xs text-zinc-700 dark:text-zinc-300">{{ number_format((float) $process['cpu_percent'], 1) }}%</td>
                            <td class="whitespace-nowrap px-3 py-2 text-xs text-zinc-700 dark:text-zinc-300">{{ number_format((float) $process['memory_percent'], 1) }}%</td>
                            <td class="whitespace-nowrap px-3 py-2 font-mono text-xs text-zinc-700 dark:text-zinc-300">{{ $process['time'] }}</td>
                            <td class="max-w-xs truncate px-3 py-2 font-mono text-xs text-zinc-700 dark:text-zinc-300" title="{{ $process['command'] }}">{{ $process['command'] }}</td>
                            <td class="whitespace-nowrap px-3 py-2">
                                <button type="button" wire:click="confirmKill({{ (int) $process['pid'] }})"
                                    class="rounded-lg border border-red-300 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50 dark:border-red-800 dark:text-red-300 dark:hover:bg-red-900/20">
                                    Signal
                                </button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($confirmPid !== null)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" wire:click.self="cancelKill">
            <div class="w-full max-w-md rounded-xl bg-white p-5 dark:bg-zinc-900" wire:click.stop>
                <h4 class="text-base font-semibold text-zinc-900 dark:text-white">Signal process {{ $confirmPid }}</h4>
                <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
                    TERM asks the process to stop. KILL forces it to stop at once. Unsaved work may be lost.
                </p>
                <div class="mt-4 flex flex-wrap gap-2">
                    <button type="button" wire:click="kill('TERM')" wire:loading.attr="disabled"
                        class="rounded-lg bg-amber-600 px-3 py-2 text-sm font-semibold text-white hover:bg-amber-700 disabled:opacity-50">
                        Send TERM
                    </button>
                    <button type="button" wire:click="kill('KILL')" wire:loading.attr="disabled"
                        class="rounded-lg bg-red-600 px-3 py-2 text-sm font-semibold text-white hover:bg-red-700 disabled:opacity-50">
                        Send KILL
                    </button>
                    <button type="button" wire:click="cancelKill"
                        class="rounded-lg border border-zinc-300 px-3 py-2 text-sm font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-800">
                        Cancel
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
