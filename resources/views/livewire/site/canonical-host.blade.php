<div class="space-y-3">
    <div>
        <p class="text-sm font-medium text-zinc-900 dark:text-white">Preferred domain</p>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">Choose the www form visitors should see. Only the other form redirects, aliases keep working.</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <select wire:model="mode" aria-label="Preferred domain"
            class="flex-1 min-w-40 px-4 py-2.5 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 text-zinc-950 dark:text-white text-sm focus:ring-2 focus:ring-purple-700 focus:border-transparent transition-all">
            <option value="">No preference</option>
            <option value="bare">Without www</option>
            <option value="www">With www</option>
        </select>
        <button type="button" wire:click="save" wire:loading.attr="disabled"
            class="px-4 py-2.5 bg-zinc-950 hover:bg-zinc-800 dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-100 text-white font-semibold rounded-lg text-sm transition-colors">
            Save
        </button>
    </div>
    @if ($message)
        <p class="text-xs {{ str_starts_with($message, 'Could') || str_contains($message, 'not valid') || str_contains($message, 'must be') ? 'text-red-600' : 'text-green-600' }}">{{ $message }}</p>
    @endif
</div>
