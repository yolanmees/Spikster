<div class="space-y-3">
    <div>
        <p class="text-sm font-medium text-zinc-900 dark:text-white">Config files</p>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">Edit the app config file in the site document root. nginx ignores these files. WordPress uses .htaccess, IIS apps use web.config. The old file is kept as a backup and can be restored.</p>
    </div>

    <div class="flex flex-wrap gap-2">
        @foreach ($this->files() as $name)
            <button type="button" wire:click="selectFile('{{ $name }}')" wire:loading.attr="disabled"
                class="px-3 py-1.5 text-xs rounded-lg font-mono {{ $file === $name ? 'bg-zinc-950 text-white dark:bg-white dark:text-zinc-950' : 'bg-zinc-100 text-zinc-700 hover:bg-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-700' }}">{{ $name }}</button>
        @endforeach
    </div>

    <textarea wire:model="content" wire:loading.attr="disabled" rows="10" spellcheck="false"
        aria-label="Config file content"
        class="w-full px-3 py-2 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 text-zinc-950 dark:text-white font-mono text-xs focus:ring-2 focus:ring-purple-700 focus:border-transparent"></textarea>

    <button type="button" wire:click="save" wire:loading.attr="disabled"
        class="px-3 py-2 text-sm rounded-lg bg-zinc-950 text-white font-medium hover:bg-zinc-800 dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-100 disabled:opacity-50">Save config file</button>

    @if ($hasBackup)
        <button type="button" wire:click="restore" wire:loading.attr="disabled"
            class="px-3 py-2 text-sm rounded-lg border border-zinc-300 dark:border-zinc-600 text-zinc-800 dark:text-zinc-200 font-medium hover:bg-zinc-100 dark:hover:bg-zinc-800 disabled:opacity-50">Restore saved version</button>
    @endif

    @if ($message)
        <p class="text-xs {{ $error ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400' }}">{{ $message }}</p>
    @endif
</div>
