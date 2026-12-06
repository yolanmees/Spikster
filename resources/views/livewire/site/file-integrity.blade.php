<div class="flex flex-wrap items-center justify-between gap-3">
    <div>
        <p class="text-sm font-medium text-zinc-900 dark:text-white">File integrity</p>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">Save a baseline of the site files, then check what changed since then.</p>
    </div>
    <div class="flex items-center gap-1.5">
        <button type="button" wire:click="generate" wire:loading.attr="disabled"
            class="px-3 py-1.5 text-sm rounded-lg font-medium bg-zinc-100 text-zinc-700 hover:bg-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-700 transition-colors">
            Save Baseline
        </button>
        <button type="button" wire:click="verify" wire:loading.attr="disabled"
            class="px-3 py-1.5 text-sm rounded-lg font-medium bg-zinc-100 text-zinc-700 hover:bg-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-700 transition-colors">
            Check Files
        </button>
    </div>

    @if ($message)
        <p class="w-full text-xs {{ $ok ? 'text-green-600 dark:text-green-400' : 'text-red-600 dark:text-red-400' }}">{{ $message }}</p>
    @endif

    @if ($changeCount !== null && $changeCount > 0)
        <ul class="w-full max-h-40 overflow-y-auto space-y-1 text-xs text-zinc-600 dark:text-zinc-400">
            @foreach ($changes as $change)
                <li class="flex gap-2">
                    <span class="font-medium uppercase">{{ $change['type'] ?? 'changed' }}</span>
                    <span class="break-all">{{ $change['file'] ?? '' }}</span>
                </li>
            @endforeach
        </ul>
    @endif
</div>
