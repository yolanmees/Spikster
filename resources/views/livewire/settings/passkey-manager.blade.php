<div class="rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-5">
    <h3 class="text-base font-semibold text-zinc-900 dark:text-white">Passkeys</h3>
    <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
        Sign in with your device instead of a password. Passkeys never leave your device.
    </p>

    @if ($passkeys !== [])
        <ul class="mt-4 divide-y divide-zinc-100 dark:divide-zinc-800">
            @foreach ($passkeys as $passkey)
                <li class="flex items-center justify-between py-3 gap-3">
                    <div>
                        <p class="text-sm font-medium text-zinc-900 dark:text-white">{{ $passkey['name'] }}</p>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">
                            {{ $passkey['last_used_at'] ? 'Last used '.$passkey['last_used_at'] : 'Never used' }}
                        </p>
                    </div>
                    <button type="button" wire:click="remove({{ $passkey['id'] }})"
                        class="text-sm text-red-600 hover:text-red-700 dark:text-red-400">Remove</button>
                </li>
            @endforeach
        </ul>
    @endif

    <div class="mt-4 flex items-center gap-3">
        <x-text-input wire:model="name" placeholder="Passkey name" maxlength="80" />
        <x-button type="button" wire:click="startRegistration" variant="primary">Add passkey</x-button>
    </div>

    @if ($options)
        <div class="mt-4 rounded-lg bg-zinc-50 dark:bg-zinc-800 p-4 text-sm" x-data="passkeyRegister(@js($options))" x-init="start()">
            <p class="text-zinc-600 dark:text-zinc-300" x-text="status"></p>
        </div>
    @endif
</div>

@script
<script>
    Alpine.data('passkeyRegister', (options) => ({
        status: 'Waiting for your device...',
        async start() {
            try {
                options.publicKey.challenge = Uint8Array.from(atob(options.publicKey.challenge.replace(/-/g, '+').replace(/_/g, '/')), c => c.charCodeAt(0));
                options.publicKey.user.id = Uint8Array.from(atob(options.publicKey.user.id.replace(/-/g, '+').replace(/_/g, '/')), c => c.charCodeAt(0));
                const credential = await navigator.credentials.create({ publicKey: options.publicKey });
                this.status = 'Saving passkey...';
                const response = {
                    id: credential.id,
                    clientDataJSON: btoa(String.fromCharCode(...new Uint8Array(credential.response.clientDataJSON))),
                    authenticatorData: btoa(String.fromCharCode(...new Uint8Array(credential.response.authenticatorData)))
                };
                $wire.finishRegistration(JSON.stringify(response));
            } catch (error) {
                this.status = 'Passkey setup failed. Please try again.';
            }
        }
    }));
</script>
@endscript
