<div class="space-y-3">
    @php
        $replica = $health['replica'] ?? [];
        $state = $replica['state'] ?? 'unknown';
        $bad = ! ($replica['healthy'] ?? false);
    @endphp

    <div class="flex items-center justify-between gap-3">
        <span class="text-sm font-medium text-zinc-700 dark:text-zinc-200">Replica</span>
        <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $bad ? 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-300' : 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300' }}">
            {{ ucfirst($state) }}
        </span>
    </div>

    <p class="text-xs text-zinc-600 dark:text-zinc-400">
        {{ $replica['reason'] ?? 'No replica status yet.' }}
    </p>

    @if (is_numeric($replica['lag_seconds'] ?? null))
        <p class="text-sm text-zinc-800 dark:text-zinc-100">{{ $replica['lag_seconds'] }} seconds behind</p>
    @endif

    @if (($replica['last_error'] ?? '') !== '')
        <p class="break-words rounded-lg bg-red-50 p-3 text-xs text-red-800 dark:bg-red-950/30 dark:text-red-300">{{ $replica['last_error'] }}</p>
    @endif

    @if ($drift !== [])
        <div class="border-t border-zinc-200 pt-3 dark:border-zinc-700">
            <p class="text-sm font-medium text-zinc-700 dark:text-zinc-200">Settings drift</p>
            @if (! ($drift['baseline_found'] ?? false))
                <p class="text-xs text-zinc-600 dark:text-zinc-400">No baseline saved yet.</p>
            @elseif (! ($drift['changed'] ?? false))
                <p class="text-xs text-zinc-600 dark:text-zinc-400">No changes found.</p>
            @else
                <ul class="mt-2 space-y-1">
                    @foreach ($drift['changes'] as $change)
                        <li class="text-xs text-zinc-800 dark:text-zinc-100">
                            {{ $change['field'] }}:
                            {{ $change['before'] === null ? 'missing' : $change['before'] }}
                            to
                            {{ $change['after'] === null ? 'missing' : $change['after'] }}
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif

    <div class="flex flex-wrap gap-2">
        <button wire:click="load" wire:loading.attr="disabled" type="button"
            class="inline-flex items-center justify-center rounded-lg border border-zinc-300 px-3 py-2 text-sm font-medium text-zinc-700 transition-colors hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800">
            Refresh
        </button>
        <button wire:click="checkDrift" wire:loading.attr="disabled" type="button"
            class="inline-flex items-center justify-center rounded-lg border border-zinc-300 px-3 py-2 text-sm font-medium text-zinc-700 transition-colors hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800">
            Check settings drift
        </button>
    </div>
</div>
