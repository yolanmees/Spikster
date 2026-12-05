<div class="space-y-4">
    <div class="flex gap-2">
        <input type="text" wire:model.defer="filter" placeholder="Search sender, subject or reason"
            class="flex-1 rounded border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm">
        <button type="button" wire:click="search" class="px-3 py-2 text-sm bg-blue-600 text-white rounded">
            Search
        </button>
    </div>

    @if ($message !== '')
        <p class="text-sm text-gray-600 dark:text-gray-300">{{ $message }}</p>
    @endif

    @if ($messages !== [])
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead>
                    <tr class="border-b dark:border-gray-600">
                        <th class="py-2">Sender</th>
                        <th class="py-2">Subject</th>
                        <th class="py-2">Score</th>
                        <th class="py-2">Reason</th>
                        <th class="py-2">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($messages as $item)
                        <tr class="border-b dark:border-gray-700">
                            <td class="py-2">{{ $item['sender'] ?? '' }}</td>
                            <td class="py-2">{{ $item['subject'] ?? '' }}</td>
                            <td class="py-2">{{ $item['score'] ?? '' }}</td>
                            <td class="py-2 text-xs">{{ $item['reason'] ?? '' }}</td>
                            <td class="py-2 space-x-2">
                                <button type="button" wire:click="view('{{ $item['id'] ?? '' }}')"
                                    class="text-blue-600 hover:underline">View</button>
                                <button type="button" wire:click="release('{{ $item['id'] ?? '' }}')"
                                    class="text-green-600 hover:underline">Release</button>
                                <button type="button" wire:click="remove('{{ $item['id'] ?? '' }}')"
                                    class="text-red-600 hover:underline">Delete</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($detail !== '')
        <div class="border rounded p-3 dark:border-gray-600">
            <div class="flex justify-between mb-2">
                <h4 class="font-semibold">Message details</h4>
                <button type="button" wire:click="close" class="text-sm text-gray-600 hover:underline">Close</button>
            </div>
            <pre class="text-xs whitespace-pre-wrap break-words">{{ $detail }}</pre>
        </div>
    @endif
</div>
