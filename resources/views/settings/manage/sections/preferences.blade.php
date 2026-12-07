<div class="mt-6 space-y-6">
    <div>
        <div class="mb-4">
            <h2 class="text-lg font-semibold text-zinc-900 dark:text-white">
                My preferences
            </h2>
        </div>
        @livewire('settings.timezone-preferences')
    </div>

    <div>
        @livewire('settings.language-preferences')
    </div>

    <div>
        @livewire('settings.notification-preferences')
    </div>

    <div>
        @livewire('settings.passkey-manager')
    </div>
</div>
