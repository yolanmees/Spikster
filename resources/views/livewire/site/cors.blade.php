<div class="space-y-3">
    <div>
        <p class="text-sm font-medium text-zinc-900 dark:text-white">CORS rules</p>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">
            Send <code class="font-mono">Access-Control-Allow-Origin</code> and
            <code class="font-mono">Access-Control-Allow-Methods</code> for this site.
            Use <code class="font-mono">*</code> as the only origin to allow every host.
        </p>
    </div>

    <div>
        <p class="mb-1 text-xs font-medium text-zinc-700 dark:text-zinc-300">Allowed origins</p>
        @if ($origins)
            <ul class="mb-2 space-y-1">
                @foreach ($origins as $index => $origin)
                    <li class="flex items-center justify-between gap-2 rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-1.5 dark:border-zinc-700 dark:bg-zinc-900">
                        <code class="min-w-0 text-xs break-all text-zinc-900 dark:text-white">{{ $origin }}</code>
                        <button type="button" wire:click="removeOrigin({{ $index }})" wire:loading.attr="disabled"
                            class="shrink-0 text-xs text-zinc-500 hover:text-red-600 dark:text-zinc-400 dark:hover:text-red-400"
                            aria-label="Remove origin {{ $origin }}">&times;</button>
                    </li>
                @endforeach
            </ul>
        @else
            <p class="mb-2 text-xs text-zinc-500 dark:text-zinc-400">No origins set. No CORS headers are sent.</p>
        @endif
        <div class="flex items-center gap-2">
            <input type="text" wire:model="newOrigin" wire:keydown.enter="addOrigin"
                placeholder="https://example.com"
                class="min-w-0 flex-1 rounded-lg border border-zinc-300 bg-white px-3 py-1.5 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-950 dark:text-white focus:ring-2 focus:ring-zinc-500" />
            <button type="button" wire:click="addOrigin" wire:loading.attr="disabled"
                class="shrink-0 rounded-lg bg-zinc-100 px-3 py-1.5 text-sm font-medium text-zinc-700 hover:bg-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-700">
                Add
            </button>
        </div>
    </div>

    <div>
        <p class="mb-1 text-xs font-medium text-zinc-700 dark:text-zinc-300">Allowed methods</p>
        <div class="mb-2 flex flex-wrap gap-2">
            @forelse ($methods as $index => $method)
                <span class="inline-flex items-center gap-1 rounded-lg border border-zinc-200 bg-zinc-50 px-2 py-1 dark:border-zinc-700 dark:bg-zinc-900">
                    <code class="text-xs text-zinc-900 dark:text-white">{{ $method }}</code>
                    <button type="button" wire:click="removeMethod({{ $index }})" wire:loading.attr="disabled"
                        class="text-xs text-zinc-500 hover:text-red-600 dark:text-zinc-400 dark:hover:text-red-400"
                        aria-label="Remove method {{ $method }}">&times;</button>
                </span>
            @empty
                <span class="text-xs text-zinc-500 dark:text-zinc-400">GET, POST, OPTIONS by default.</span>
            @endforelse
        </div>
        <div class="flex items-center gap-2">
            <select wire:model="newMethod"
                class="min-w-0 flex-1 rounded-lg border border-zinc-300 bg-white px-3 py-1.5 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-950 dark:text-white focus:ring-2 focus:ring-zinc-500">
                @foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS', 'HEAD'] as $option)
                    <option value="{{ $option }}">{{ $option }}</option>
                @endforeach
            </select>
            <button type="button" wire:click="addMethod" wire:loading.attr="disabled"
                class="shrink-0 rounded-lg bg-zinc-100 px-3 py-1.5 text-sm font-medium text-zinc-700 hover:bg-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-700">
                Add
            </button>
        </div>
    </div>

    <div class="flex items-center gap-2">
        <button type="button" wire:click="save" wire:loading.attr="disabled"
            class="rounded-lg bg-zinc-950 px-3 py-1.5 text-sm font-medium text-white hover:bg-zinc-800 dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-100 disabled:opacity-50">
            Save CORS
        </button>
        <button type="button" wire:click="clear" wire:loading.attr="disabled"
            class="rounded-lg px-3 py-1.5 text-sm font-medium text-zinc-600 hover:text-red-600 dark:text-zinc-400 dark:hover:text-red-400">
            Clear
        </button>
    </div>

    @if ($message)
        <p class="text-xs {{ $error ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400' }}">{{ $message }}</p>
    @endif
</div>
