<div class="space-y-3">
    <form wire:submit="create" class="flex flex-wrap items-center gap-2">
        <label class="text-sm text-gray-600 dark:text-gray-300" for="staging-domain-{{ $wordpress->getKey() }}">Staging domain</label>
        <input id="staging-domain-{{ $wordpress->getKey() }}" type="text" wire:model="stagingDomain"
               class="min-w-0 flex-1 rounded border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-600 dark:bg-zinc-800"
               placeholder="staging.example.com">
        <button type="submit" class="rounded bg-blue-600 px-3 py-2 text-sm text-white">Create staging</button>
    </form>

    <p class="text-xs text-gray-500 dark:text-gray-400">The copy gets its own database and a checked URL replace.</p>

    @if ($stagingCopies->isNotEmpty())
        <div class="rounded border border-zinc-200 p-3 text-sm dark:border-zinc-700">
            <label class="block font-medium text-gray-700 dark:text-gray-200" for="staging-copy-{{ $wordpress->getKey() }}">Push from staging</label>
            <select id="staging-copy-{{ $wordpress->getKey() }}" wire:model="stagingId"
                    class="mt-1 w-full rounded border border-zinc-300 bg-white px-2 py-1 dark:border-zinc-600 dark:bg-zinc-800">
                <option value="">Choose a staging copy</option>
                @foreach ($stagingCopies as $stagingCopy)
                    <option value="{{ $stagingCopy->getKey() }}">{{ $stagingCopy->staging_domain }}</option>
                @endforeach
            </select>
            <div class="mt-2 flex flex-wrap gap-4">
                @foreach (['database', 'uploads', 'plugins', 'themes'] as $part)
                    <label class="flex items-center gap-1.5">
                        <input type="checkbox" value="{{ $part }}" wire:model="parts">
                        <span>{{ $part }}</span>
                    </label>
                @endforeach
            </div>
            <button type="button" wire:click="push" class="mt-2 rounded bg-blue-600 px-3 py-2 text-sm text-white">Push selected parts</button>
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">A push saves a backup before it changes the production URLs.</p>
            <button type="button" wire:click="delete" wire:confirm="Delete this staging copy, its database and its files?"
                    class="mt-2 rounded bg-red-600 px-3 py-2 text-sm text-white">Delete staging copy</button>
        </div>
    @endif

    @if ($message !== '')
        <p class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
    @endif

    @if ($output !== '')
        <pre class="max-h-64 overflow-auto rounded bg-zinc-100 p-3 text-xs dark:bg-zinc-800">{{ $output }}</pre>
    @endif
</div>
