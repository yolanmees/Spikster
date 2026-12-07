<div class="space-y-3">
    <p class="text-xs text-zinc-500 dark:text-zinc-400">Copy or move one file in this site web folder to another site you can manage. Use paths relative to the site web folder. Existing files are never overwritten.</p>

    @if($message)
        <p class="rounded-lg px-3 py-2 text-sm {{ $error ? 'bg-red-50 text-red-700 dark:bg-red-900/20 dark:text-red-300' : 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/20 dark:text-emerald-300' }}">{{ $message }}</p>
    @endif

    <div>
        <label class="block mb-1 text-sm font-medium text-zinc-700 dark:text-zinc-300">Target site</label>
        <select wire:model="targetSiteId" class="w-full rounded-lg border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
            <option value="">Pick a site</option>
            @foreach($targets as $target)
                <option value="{{ $target['site_id'] }}">{{ $target['label'] }}</option>
            @endforeach
        </select>
        @error('targetSiteId') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
    </div>

    <div>
        <label class="block mb-1 text-sm font-medium text-zinc-700 dark:text-zinc-300">Source file path</label>
        <input type="text" wire:model="sourcePath" placeholder="public/photo.png" class="w-full rounded-lg border border-zinc-200 bg-white px-3 py-2 font-mono text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
    </div>

    <div>
        <label class="block mb-1 text-sm font-medium text-zinc-700 dark:text-zinc-300">Target file path</label>
        <input type="text" wire:model="targetPath" placeholder="public/photo.png" class="w-full rounded-lg border border-zinc-200 bg-white px-3 py-2 font-mono text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
    </div>

    <div class="flex gap-2">
        <button type="button" wire:click="transfer('copy')" wire:loading.attr="disabled" class="rounded-lg bg-purple-700 px-4 py-2 text-sm font-medium text-white hover:bg-purple-800 disabled:opacity-50">Copy file</button>
        <button type="button" wire:click="transfer('move')" wire:loading.attr="disabled" class="rounded-lg border border-zinc-200 px-4 py-2 text-sm font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-800 disabled:opacity-50">Move file</button>
    </div>
</div>
