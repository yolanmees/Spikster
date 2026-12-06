<div class="space-y-4">
    <p class="text-sm text-gray-600 dark:text-gray-300">
        Open a shared mailbox in webmail or in any IMAP client. Use your panel password with the master login name.
    </p>

    @if ($message !== '')
        <p class="text-sm text-green-600 dark:text-green-400">{{ $message }}</p>
    @endif

    @if ($error !== '')
        <p class="text-sm text-red-600 dark:text-red-400">{{ $error }}</p>
    @endif

    @if ($mailboxes === [])
        <p class="text-sm text-gray-500 dark:text-gray-400">No mailboxes are shared with you on this site.</p>
    @else
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <div class="md:col-span-1">
                <label class="block text-sm font-medium">Shared mailbox</label>
                <select wire:model="accountId" class="w-full rounded border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm">
                    <option value="">Choose a mailbox</option>
                    @foreach ($mailboxes as $mailbox)
                        <option value="{{ $mailbox['id'] }}">{{ $mailbox['email'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="md:col-span-2 flex items-end">
                <button type="button" wire:click="open" class="px-3 py-2 text-sm bg-blue-600 text-white rounded">
                    Show login details
                </button>
            </div>
        </div>
    @endif

    @if ($settings !== [])
        <dl class="text-sm divide-y divide-gray-200 dark:divide-gray-700">
            <div class="flex justify-between py-2">
                <dt class="text-gray-500 dark:text-gray-400">Login name</dt>
                <dd class="font-mono">{{ $settings['username'] }}</dd>
            </div>
            <div class="flex justify-between py-2">
                <dt class="text-gray-500 dark:text-gray-400">IMAP</dt>
                <dd class="font-mono">{{ $settings['imap_host'] }}:{{ $settings['imap_port'] }} (SSL)</dd>
            </div>
            <div class="flex justify-between py-2">
                <dt class="text-gray-500 dark:text-gray-400">SMTP</dt>
                <dd class="font-mono">{{ $settings['smtp_host'] }}:{{ $settings['smtp_port'] }} (TLS)</dd>
            </div>
        </dl>
    @endif
</div>
