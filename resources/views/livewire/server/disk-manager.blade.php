<div class="space-y-3">
    <div class="flex items-center justify-between">
        <p class="text-xs text-zinc-500 dark:text-zinc-400">Mounted file systems</p>
        <button wire:click="refresh" type="button"
            class="inline-flex items-center rounded-lg border border-zinc-200 bg-white px-2.5 py-1 text-xs font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200">
            Refresh
        </button>
    </div>

    @if ($error)
        <p class="text-xs text-red-600 dark:text-red-400">{{ $error }}</p>
    @elseif ($loading)
        <p class="text-xs text-zinc-500 dark:text-zinc-400">Loading disks...</p>
    @elseif (count($disks) === 0)
        <p class="text-xs text-zinc-500 dark:text-zinc-400">No disks found.</p>
    @else
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="text-zinc-500 dark:text-zinc-400">
                    <tr>
                        <th class="py-1.5 pr-3 font-medium">Mount</th>
                        <th class="py-1.5 pr-3 font-medium">File system</th>
                        <th class="py-1.5 pr-3 font-medium">Size</th>
                        <th class="py-1.5 pr-3 font-medium">Used</th>
                        <th class="py-1.5 pr-3 font-medium">Free</th>
                        <th class="py-1.5 font-medium">Use</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($disks as $disk)
                        <tr>
                            <td class="py-2 pr-3 font-medium text-zinc-950 dark:text-white">{{ $disk['mount_point'] ?? '' }}</td>
                            <td class="py-2 pr-3 text-zinc-600 dark:text-zinc-300">{{ $disk['filesystem'] ?? '' }}</td>
                            <td class="py-2 pr-3 text-zinc-600 dark:text-zinc-300">{{ $this->formatBytes($disk['size_bytes'] ?? 0) }}</td>
                            <td class="py-2 pr-3 text-zinc-600 dark:text-zinc-300">{{ $this->formatBytes($disk['used_bytes'] ?? 0) }}</td>
                            <td class="py-2 pr-3 text-zinc-600 dark:text-zinc-300">{{ $this->formatBytes($disk['free_bytes'] ?? 0) }}</td>
                            <td class="py-2">
                                <div class="flex items-center gap-2">
                                    <div class="h-1.5 w-16 rounded-full bg-zinc-200 dark:bg-zinc-700">
                                        <div class="h-1.5 rounded-full {{ ($disk['use_percent'] ?? 0) >= 90 ? 'bg-red-500' : 'bg-purple-700' }}"
                                            style="width: {{ min(100, max(0, (int) ($disk['use_percent'] ?? 0))) }}%"></div>
                                    </div>
                                    <span class="text-zinc-600 dark:text-zinc-300">{{ (int) ($disk['use_percent'] ?? 0) }}%</span>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
