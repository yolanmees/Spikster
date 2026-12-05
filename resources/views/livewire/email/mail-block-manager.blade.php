<div class="space-y-4">
    <p class="text-sm text-gray-600 dark:text-gray-300">
        Stop one mailbox from sending mail for a set time. Sending is blocked at once, including rate limited sends.
    </p>

    @if ($message !== '')
        <p class="text-sm text-green-600 dark:text-green-400">{{ $message }}</p>
    @endif

    @if ($error !== '')
        <p class="text-sm text-red-600 dark:text-red-400">{{ $error }}</p>
    @endif

    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div>
            <label class="block text-sm font-medium">Mailbox</label>
            <input type="email" wire:model.defer="email" placeholder="user@{{ $site->domain }}"
                class="w-full rounded border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm">
            @error('email') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
        </div>
        <div>
            <label class="block text-sm font-medium">Minutes</label>
            <input type="number" min="1" max="10080" wire:model.defer="minutes"
                class="w-full rounded border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm">
            @error('minutes') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
        </div>
        <div>
            <label class="block text-sm font-medium">Reason</label>
            <input type="text" wire:model.defer="reason" maxlength="255"
                class="w-full rounded border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm">
            @error('reason') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
        </div>
    </div>

    <button type="button" wire:click="block" class="px-3 py-2 text-sm bg-blue-600 text-white rounded">
        Block mailbox
    </button>

    @if ($blocks !== [])
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead>
                    <tr class="border-b dark:border-gray-600">
                        <th class="py-2">Mailbox</th>
                        <th class="py-2">Reason</th>
                        <th class="py-2">Blocked until</th>
                        <th class="py-2">Status</th>
                        <th class="py-2">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($blocks as $block)
                        <tr class="border-b dark:border-gray-700">
                            <td class="py-2">{{ $block['email'] }}</td>
                            <td class="py-2">{{ $block['reason'] ?? 'None' }}</td>
                            <td class="py-2">{{ $block['blocked_until'] ?? 'Until released' }}</td>
                            <td class="py-2">{{ $block['active'] ? 'Blocked' : 'Expired' }}</td>
                            <td class="py-2">
                                <button type="button" wire:click="unblock({{ $block['id'] }})"
                                    class="text-red-600 hover:underline">Release</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p class="text-sm text-gray-500 dark:text-gray-400">No blocked mailboxes.</p>
    @endif
</div>
