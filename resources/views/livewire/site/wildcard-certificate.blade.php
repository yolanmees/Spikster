<div class="space-y-3">
    <div>
        <p class="text-sm font-medium text-zinc-900 dark:text-white">Wildcard certificate</p>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">Issue one certificate for the site domain and *.{{ $site->domain }}. Certbot uses the Cloudflare token saved in Settings and handles the DNS challenge for you.</p>
    </div>

    <div>
        <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300" for="wildcard-domain">Domain</label>
        <input id="wildcard-domain" type="text" wire:model="domain"
            class="mt-1 w-full rounded-lg border border-zinc-300 dark:border-zinc-600 bg-white dark:bg-zinc-800 text-sm text-zinc-900 dark:text-white px-2 py-1.5">
        @error('domain')
            <p class="text-xs text-red-600">{{ $message }}</p>
        @enderror
    </div>

    <button type="button" wire:click="issue" wire:loading.attr="disabled"
        class="inline-flex items-center justify-center px-4 py-2 text-sm font-semibold rounded-lg bg-zinc-950 hover:bg-zinc-800 dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-100 text-white transition-colors disabled:opacity-50">
        Issue wildcard certificate
    </button>

    @if ($status)
        <p class="text-xs {{ str_starts_with($status, 'Could') ? 'text-red-600' : 'text-green-600' }}">{{ $status }}</p>
    @endif
</div>
