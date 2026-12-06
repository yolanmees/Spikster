<div class="space-y-4">
    <p class="text-sm text-gray-600 dark:text-gray-300">
        Send mail sent to one address to every member. Members can be mailboxes on this server or outside addresses.
    </p>

    @if ($message !== '')
        <p class="text-sm text-green-600 dark:text-green-400">{{ $message }}</p>
    @endif

    @if ($error !== '')
        <p class="text-sm text-red-600 dark:text-red-400">{{ $error }}</p>
    @endif

    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div>
            <label class="block text-sm font-medium">List address</label>
            <input type="email" wire:model.defer="address" placeholder="team@{{ $site->domain }}"
                class="w-full rounded border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm">
        </div>
        <div>
            <label class="block text-sm font-medium">Description</label>
            <input type="text" wire:model.defer="description" maxlength="255"
                class="w-full rounded border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm">
        </div>
    </div>

    <div>
        <label class="block text-sm font-medium">Members, one per line</label>
        <textarea wire:model.defer="membersText" rows="4"
            placeholder="one@example.com&#10;two@example.com"
            class="w-full rounded border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm"></textarea>
    </div>

    <button type="button" wire:click="create" class="px-3 py-2 text-sm bg-blue-600 text-white rounded">
        Create mailing list
    </button>

    @if ($lists !== [])
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead>
                    <tr class="border-b dark:border-gray-600">
                        <th class="py-2">Address</th>
                        <th class="py-2">Members</th>
                        <th class="py-2">Description</th>
                        <th class="py-2">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($lists as $list)
                        <tr class="border-b dark:border-gray-700">
                            <td class="py-2">{{ $list['address'] }}</td>
                            <td class="py-2">{{ $list['members'] }}</td>
                            <td class="py-2">{{ $list['description'] ?? '-' }}</td>
                            <td class="py-2">
                                <button type="button" wire:click="delete({{ $list['id'] }})"
                                    class="text-red-600 hover:underline">Delete</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p class="text-sm text-gray-500 dark:text-gray-400">No mailing lists yet.</p>
    @endif
</div>
