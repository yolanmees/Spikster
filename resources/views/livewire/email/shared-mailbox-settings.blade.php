<div class="space-y-4">
    <p class="text-sm text-gray-600 dark:text-gray-300">
        Change the quota, mail filters and autoresponder of a mailbox shared with you for management.
    </p>

    @if ($status !== '')
        <p class="text-sm text-green-600 dark:text-green-400">{{ $status }}</p>
    @endif

    @if ($error !== '')
        <p class="text-sm text-red-600 dark:text-red-400">{{ $error }}</p>
    @endif

    @if ($accounts === [])
        <p class="text-sm text-gray-500 dark:text-gray-400">No mailboxes with manage access are available on this site.</p>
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
            <div class="md:col-span-2 flex items-end">
                <button type="button" wire:click="refresh" class="px-3 py-2 text-sm bg-blue-600 text-white rounded">
                    Reload settings
                </button>
            </div>
        </div>
    @endif

    @if ($hasDetails)
        <form wire:submit="saveFilters" class="space-y-3 border-t border-gray-200 dark:border-gray-700 pt-4">
            <h4 class="text-sm font-semibold text-gray-900 dark:text-white">Quota and mail filters</h4>

            @if ($quotaUsage !== [])
                <p class="text-xs text-gray-500 dark:text-gray-400">
                    Used {{ $quotaUsage['used_formatted'] }} of {{ $quotaUsage['quota_formatted'] }}
                </p>
            @endif

            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium">Quota in MB</label>
                    <input wire:model="quota_mb" type="number" min="100" max="10240" step="100"
                        class="w-full rounded border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm">
                    @error('quota_mb') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium">Spam score</label>
                    <input wire:model="spam_score" type="number" min="0" max="10" step="0.1"
                        class="w-full rounded border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm">
                    @error('spam_score') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="space-y-2 text-sm">
                <label class="flex items-center gap-2">
                    <input wire:model="spam_filter" type="checkbox" class="h-4 w-4 rounded border-gray-300">
                    <span class="text-gray-700 dark:text-gray-300">Enable spam filter</span>
                </label>
                <label class="flex items-center gap-2">
                    <input wire:model="antivirus" type="checkbox" class="h-4 w-4 rounded border-gray-300">
                    <span class="text-gray-700 dark:text-gray-300">Enable virus scanning</span>
                </label>
                <label class="flex items-center gap-2">
                    <input wire:model="is_active" type="checkbox" class="h-4 w-4 rounded border-gray-300">
                    <span class="text-gray-700 dark:text-gray-300">Mailbox active</span>
                </label>
            </div>

            <button type="submit" class="px-3 py-2 text-sm bg-purple-700 text-white rounded">Save settings</button>
        </form>

        <form wire:submit="saveAutoresponder" class="space-y-3 border-t border-gray-200 dark:border-gray-700 pt-4">
            <h4 class="text-sm font-semibold text-gray-900 dark:text-white">Autoresponder</h4>

            <div>
                <label class="block text-sm font-medium">Subject</label>
                <input wire:model="subject" type="text"
                    class="w-full rounded border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm">
                @error('subject') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="block text-sm font-medium">Message</label>
                <textarea wire:model="message" rows="4"
                    class="w-full rounded border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm"></textarea>
                @error('message') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium">Start date</label>
                    <input wire:model="start_date" type="date"
                        class="w-full rounded border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm">
                    @error('start_date') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium">End date</label>
                    <input wire:model="end_date" type="date"
                        class="w-full rounded border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm">
                    @error('end_date') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <label class="flex items-center gap-2 text-sm">
                    <input wire:model="auto_enabled" type="checkbox" class="h-4 w-4 rounded border-gray-300">
                    <span class="text-gray-700 dark:text-gray-300">Enabled</span>
                </label>
                <button type="submit" class="px-3 py-2 text-sm bg-purple-700 text-white rounded">Save autoresponder</button>
                @if ($hasAutoresponder)
                    <button type="button" wire:click="disableAutoresponder" wire:confirm="Disable this autoresponder?"
                        class="px-3 py-2 text-sm bg-red-600 text-white rounded">Disable autoresponder</button>
                @endif
            </div>
        </form>
    @endif
</div>
