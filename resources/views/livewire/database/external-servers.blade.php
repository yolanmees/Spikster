<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-sm font-medium text-zinc-900 dark:text-white">External database servers</p>
            <p class="text-xs text-zinc-500 dark:text-zinc-400">Store a server once, then test the connection from here.</p>
        </div>
    </div>

    @can('database.create')
        <form wire:submit="save" class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div>
                <label class="block text-xs text-zinc-600 dark:text-zinc-400" for="ext-name">Name</label>
                <input id="ext-name" wire:model="name" type="text" class="mt-1 w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-600 dark:bg-zinc-700 dark:text-white">
                @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-xs text-zinc-600 dark:text-zinc-400" for="ext-host">Host</label>
                <input id="ext-host" wire:model="host" type="text" placeholder="db.example.com" class="mt-1 w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-600 dark:bg-zinc-700 dark:text-white">
                @error('host') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-xs text-zinc-600 dark:text-zinc-400" for="ext-port">Port</label>
                <input id="ext-port" wire:model="port" type="number" min="1" max="65535" class="mt-1 w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-600 dark:bg-zinc-700 dark:text-white">
                @error('port') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-xs text-zinc-600 dark:text-zinc-400" for="ext-user">User</label>
                <input id="ext-user" wire:model="dbUsername" type="text" class="mt-1 w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-600 dark:bg-zinc-700 dark:text-white">
                @error('dbUsername') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <div class="sm:col-span-2">
                <label class="block text-xs text-zinc-600 dark:text-zinc-400" for="ext-password">Password</label>
                <input id="ext-password" wire:model="password" type="password" class="mt-1 w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-600 dark:bg-zinc-700 dark:text-white">
                @error('password') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <div class="sm:col-span-2">
                <x-primary-button type="submit" wire:loading.attr="disabled" wire:target="save">Add server</x-primary-button>
            </div>
        </form>
    @endcan

    @if ($servers->isNotEmpty())
        <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
            @foreach ($servers as $server)
                <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <div>
                        <p class="text-sm font-medium text-zinc-900 dark:text-white">{{ $server->name }}</p>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $server->username }} at {{ $server->host }}:{{ $server->port }}</p>
                    </div>
                    <div class="flex gap-2">
                        @can('database.view')
                            <x-secondary-button wire:click="test({{ $server->id }})" wire:loading.attr="disabled" wire:target="test">Test</x-secondary-button>
                        @endcan
                        @can('database.delete')
                            <x-danger-button wire:click="remove({{ $server->id }})" wire:loading.attr="disabled" wire:target="remove">Remove</x-danger-button>
                        @endcan
                    </div>
                </li>
            @endforeach
        </ul>
    @else
        <p class="text-sm text-zinc-500 dark:text-zinc-400">No external servers saved yet.</p>
    @endif

    @if ($message !== '')
        <x-alert :type="$error ? 'error' : 'success'">{{ $message }}</x-alert>
    @endif
</div>
