<div class="space-y-4">
    <p class="text-sm text-gray-600 dark:text-gray-300">
        Share one mailbox with another panel user. Read access shows the mailbox in the panel. Manage access also allows changes to the mailbox.
    </p>

    @if ($message !== '')
        <p class="text-sm text-green-600 dark:text-green-400">{{ $message }}</p>
    @endif

    @if ($error !== '')
        <p class="text-sm text-red-600 dark:text-red-400">{{ $error }}</p>
    @endif

    @if (! $canManage)
        @if ($myMailboxes === [])
            <p class="text-sm text-gray-500 dark:text-gray-400">No mailboxes are shared with you on this site.</p>
        @else
            <ul class="text-sm divide-y divide-gray-200 dark:divide-gray-700">
                @foreach ($myMailboxes as $mailbox)
                    <li class="flex justify-between py-2">
                        <span class="font-mono">{{ $mailbox['email'] }}</span>
                        <span class="text-gray-500 dark:text-gray-400">{{ ucfirst($mailbox['access']) }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    @else
        @if ($accounts === [])
            <p class="text-sm text-gray-500 dark:text-gray-400">No mailboxes on this site yet.</p>
        @else
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div class="md:col-span-1">
                    <label class="block text-sm font-medium">Mailbox</label>
                    <select wire:model="accountId" class="w-full rounded border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm">
                        <option value="">Choose a mailbox</option>
                        @foreach ($accounts as $account)
                            <option value="{{ $account['id'] }}">{{ $account['email'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium">Panel user email</label>
                    <input type="email" wire:model.defer="userEmail" placeholder="user@example.com"
                        class="w-full rounded border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium">Access</label>
                    <select wire:model.defer="access" class="w-full rounded border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm">
                        <option value="read">Read</option>
                        <option value="manage">Manage</option>
                    </select>
                </div>
            </div>

            <button type="button" wire:click="grant" class="px-3 py-2 text-sm bg-blue-600 text-white rounded">
                Save access
            </button>

            @if ($shares !== [])
                <table class="w-full text-sm text-left">
                    <thead>
                        <tr class="border-b dark:border-gray-600">
                            <th class="py-2">User</th>
                            <th class="py-2">Access</th>
                            <th class="py-2">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($shares as $share)
                            <tr class="border-b dark:border-gray-700">
                                <td class="py-2">{{ $share['name'] }} ({{ $share['email'] }})</td>
                                <td class="py-2">{{ ucfirst($share['access']) }}</td>
                                <td class="py-2">
                                    <button type="button" wire:click="revoke({{ $share['id'] }})" class="text-red-600 hover:underline">Remove</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <p class="text-sm text-gray-500 dark:text-gray-400">This mailbox is not shared yet.</p>
            @endif
        @endif
    @endif
</div>
