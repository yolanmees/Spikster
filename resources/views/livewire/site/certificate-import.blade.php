<div class="space-y-3">
    <div>
        <p class="text-sm font-medium text-zinc-900 dark:text-white">Import a certificate</p>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">Paste a PEM certificate, intermediate chain and private key for {{ $site->domain }}. The old certificate stays in place if validation or install fails.</p>
    </div>

    @foreach (['certificate' => 'Certificate', 'chain' => 'Intermediate chain', 'privateKey' => 'Private key'] as $fieldName => $fieldLabel)
        <div>
            <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300" for="cert-{{ $fieldName }}">{{ $fieldLabel }}</label>
            <textarea id="cert-{{ $fieldName }}" wire:model="{{ $fieldName }}" rows="3" spellcheck="false"
                class="mt-1 w-full rounded-lg border border-zinc-300 dark:border-zinc-600 bg-white dark:bg-zinc-800 text-xs font-mono text-zinc-900 dark:text-white px-2 py-1.5"
                placeholder="-----BEGIN CERTIFICATE-----"></textarea>
            @error($fieldName)
                <p class="text-xs text-red-600">{{ $status }}</p>
            @enderror
        </div>
    @endforeach

    <button type="button" wire:click="import" wire:loading.attr="disabled"
        class="inline-flex items-center justify-center px-4 py-2 text-sm font-semibold rounded-lg bg-zinc-950 hover:bg-zinc-800 dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-100 text-white transition-colors disabled:opacity-50">
        Import certificate
    </button>

    @if ($status)
        <p class="text-xs {{ str_starts_with($status, 'Could') ? 'text-red-600' : 'text-green-600' }}">{{ $status }}</p>
    @endif
</div>
