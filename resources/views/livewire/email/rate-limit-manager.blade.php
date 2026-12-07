<div class="space-y-4">
    <p class="text-sm text-gray-600 dark:text-gray-300">
        Set hourly or daily sending limits for one mailbox or for the whole domain. A warning goes out at the chosen level.
    </p>

    @if ($message !== '')
        <p class="text-sm text-green-600 dark:text-green-400">{{ $message }}</p>
    @endif

    @if ($error !== '')
        <p class="text-sm text-red-600 dark:text-red-400">{{ $error }}</p>
    @endif

    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div>
            <label class="block text-sm font-medium">Scope</label>
            <select wire:model="scope" class="w-full rounded border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm">
                <option value="mailbox">Mailbox</option>
                <option value="domain">Domain</option>
            </select>
            @error('scope') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
        </div>
        <div>
            <label class="block text-sm font-medium">Target</label>
            <input type="text" wire:model.defer="target" placeholder="user@{{ $site->domain }}"
                class="w-full rounded border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm">
            @error('target') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
        </div>
        <div class="flex items-end gap-3">
            <label class="text-sm">
                <input type="checkbox" wire:model="enabled" class="mr-1"> Enabled
            </label>
        </div>
        <div>
            <label class="block text-sm font-medium">Hourly limit</label>
            <input type="number" min="1" wire:model.defer="hourlyLimit"
                class="w-full rounded border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm">
            @error('hourlyLimit') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
        </div>
        <div>
            <label class="block text-sm font-medium">Daily limit</label>
            <input type="number" min="1" wire:model.defer="dailyLimit"
                class="w-full rounded border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm">
            @error('dailyLimit') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
        </div>
        <div>
            <label class="block text-sm font-medium">Warn at percent</label>
            <input type="number" min="1" max="100" wire:model.defer="warnPercent"
                class="w-full rounded border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm">
            @error('warnPercent') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
        </div>
    </div>

    <button type="button" wire:click="save" class="px-3 py-2 text-sm bg-blue-600 text-white rounded">
        Save limit
    </button>

    @if ($rules !== [])
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead>
                    <tr class="border-b dark:border-gray-600">
                        <th class="py-2">Target</th>
                        <th class="py-2">Hourly</th>
                        <th class="py-2">Daily</th>
                        <th class="py-2">Status</th>
                        <th class="py-2">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rules as $rule)
                        <tr class="border-b dark:border-gray-700">
                            <td class="py-2">{{ $rule['scope'] }}: {{ $rule['target'] }}</td>
                            <td class="py-2">{{ $rule['hour']['sent'] }} / {{ $rule['hour']['limit'] ?? 'none' }}</td>
                            <td class="py-2">{{ $rule['day']['sent'] }} / {{ $rule['day']['limit'] ?? 'none' }}</td>
                            <td class="py-2">{{ $rule['enabled'] ? 'Active' : 'Disabled' }}</td>
                            <td class="py-2">
                                <button type="button" wire:click="remove({{ $rule['id'] }})"
                                    class="text-red-600 hover:underline">Delete</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p class="text-sm text-gray-500 dark:text-gray-400">No rate limits yet.</p>
    @endif
</div>
