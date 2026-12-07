<div class="space-y-3">
    <div class="flex items-center gap-3">
        <span class="text-sm text-gray-600 dark:text-gray-300">
            Server IP: <span class="font-mono">{{ $site->server?->ip ?? 'not set' }}</span>
        </span>
        <button type="button" wire:click="check" class="px-3 py-2 text-sm bg-blue-600 text-white rounded">
            Check reputation
        </button>
    </div>

    @if ($message !== '')
        <p class="text-sm text-gray-600 dark:text-gray-300">{{ $message }}</p>
    @endif

    @if ($results !== [])
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead>
                    <tr class="border-b dark:border-gray-600">
                        <th class="py-2">Blocklist</th>
                        <th class="py-2">Result</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($results as $result)
                        <tr class="border-b dark:border-gray-700">
                            <td class="py-2 font-mono">{{ $result['zone'] ?? '' }}</td>
                            <td class="py-2">
                                @if (! empty($result['error']))
                                    {{ $result['error'] }}
                                @elseif ($result['listed'] ?? false)
                                    Listed
                                @else
                                    Clean
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
