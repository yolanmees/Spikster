<div class="space-y-4">
    <div class="flex gap-2">
        <input type="text" wire:model.defer="filter" placeholder="Search ID, sender or recipient"
            class="flex-1 rounded border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm">
        <button type="button" wire:click="search" class="px-3 py-2 text-sm bg-blue-600 text-white rounded">
            Search
        </button>
    </div>

    @if ($message !== '')
        <p class="text-sm text-gray-600 dark:text-gray-300">{{ $message }}</p>
    @endif

    @if ($traceQueueId !== '')
        <div class="rounded border border-gray-300 dark:border-gray-600 p-3">
            <p class="text-sm font-semibold mb-2 dark:text-white">Trace for {{ $traceQueueId }}</p>
            <pre class="text-xs overflow-x-auto whitespace-pre-wrap dark:text-gray-300">{{ implode("\n", $trace) }}</pre>
        </div>
    @endif

    @if ($queue !== [])
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead>
                    <tr class="border-b dark:border-gray-600">
                        <th class="py-2">ID</th>
                        <th class="py-2">Sender</th>
                        <th class="py-2">Recipient</th>
                        <th class="py-2">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($queue as $item)
                        <tr class="border-b dark:border-gray-700">
                            <td class="py-2 font-mono">{{ $item['id'] ?? '' }}</td>
                            <td class="py-2">{{ $item['sender'] ?? '' }}</td>
                            <td class="py-2">{{ $item['recipient'] ?? '' }}</td>
                            <td class="py-2 space-x-2">
                                <button type="button" wire:click="hold('{{ $item['id'] ?? '' }}')"
                                    class="text-yellow-600 hover:underline">Hold</button>
                                <button type="button" wire:click="release('{{ $item['id'] ?? '' }}')"
                                    class="text-green-600 hover:underline">Release</button>
                                <button type="button" wire:click="trace('{{ $item['id'] ?? '' }}')"
                                    class="text-blue-600 hover:underline">Trace</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
