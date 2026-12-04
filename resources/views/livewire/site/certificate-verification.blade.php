<div class="space-y-3">
    @if($result['checked'])
        <div class="flex flex-wrap items-center gap-2 text-sm">
            <span class="inline-flex items-center rounded-full px-2.5 py-1 font-medium {{ $result['hostname_match'] ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200' : 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200' }}">
                {{ $result['hostname_match'] ? 'Hostname OK' : 'Hostname mismatch' }}
            </span>
            <span class="inline-flex items-center rounded-full px-2.5 py-1 font-medium {{ $result['chain_valid'] ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200' : 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200' }}">
                {{ $result['chain_valid'] ? 'Chain trusted' : 'Chain not trusted' }}
            </span>
        </div>

        @if($result['valid_to'])
            <p class="text-sm text-zinc-600 dark:text-zinc-400">Valid until {{ $result['valid_to'] }}</p>
        @endif

        @if(count($result['errors']))
            <ul class="list-disc space-y-1 pl-5 text-sm text-amber-800 dark:text-amber-300">
                @foreach($result['errors'] as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @else
            <p class="text-sm text-emerald-700 dark:text-emerald-300">Certificate covers this site and the chain is trusted.</p>
        @endif
    @else
        <p class="text-sm text-zinc-500 dark:text-zinc-400">
            {{ $result['errors'][0] ?? 'No certificate checked yet.' }}
        </p>
    @endif

    <button type="button" wire:click="check" wire:loading.attr="disabled"
        class="inline-flex items-center justify-center gap-2 rounded-lg border border-zinc-200 px-3 py-2 text-sm font-medium text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800 transition-colors">
        Verify again
    </button>
</div>
