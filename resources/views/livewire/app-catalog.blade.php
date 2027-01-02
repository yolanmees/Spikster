<div class="space-y-6">
    @if (session()->has('success'))
        <div class="rounded-lg border-l-4 border-green-400 bg-green-50 p-4 dark:bg-green-900/20">
            <p class="text-sm font-medium text-green-800 dark:text-green-300">{{ session('success') }}</p>
        </div>
    @endif

    @if (session()->has('error'))
        <div class="rounded-lg border-l-4 border-red-400 bg-red-50 p-4 dark:bg-red-900/20">
            <p class="text-sm font-medium text-red-800 dark:text-red-300">{{ session('error') }}</p>
        </div>
    @endif

    <div>
        <h2 class="text-sm font-medium text-zinc-900 dark:text-white">Pick an app</h2>
        <div class="mt-3 grid gap-4 sm:grid-cols-2">
            @foreach ($apps as $app)
                <button type="button" wire:click="selectApp('{{ $app['key'] }}')"
                    class="rounded-lg border p-4 text-left transition @if ($appKey === $app['key']) border-purple-700 bg-purple-50 dark:bg-purple-900/30 @else border-zinc-200 hover:border-purple-500 dark:border-zinc-700 @endif">
                    <span class="block text-sm font-semibold text-zinc-900 dark:text-white">{{ $app['name'] }}</span>
                    <span class="mt-1 block text-xs text-zinc-600 dark:text-zinc-400">{{ $app['description'] }}</span>
                    <span class="mt-2 block text-[0.65rem] uppercase tracking-wide text-purple-700 dark:text-purple-300">{{ $app['category'] }}</span>
                    @if (($app['review_count'] ?? 0) > 0)
                        <span class="mt-1 block text-xs text-zinc-500 dark:text-zinc-400">{{ $app['average_rating'] }} ({{ $app['review_count'] }} reviews)</span>
                    @endif
                </button>
            @endforeach
        </div>
    </div>

    <form wire:submit.prevent="submit" class="space-y-4">
        <div>
            <label for="catalog-server" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Server</label>
            <select id="catalog-server" wire:model="serverId"
                class="mt-1 block w-full rounded-md border-zinc-300 shadow-sm dark:border-zinc-600 dark:bg-zinc-700 dark:text-white sm:text-sm">
                @foreach ($servers as $server)
                    <option value="{{ $server->id }}">{{ $server->name }}</option>
                @endforeach
            </select>
            @error('serverId') <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="catalog-domain" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Domain</label>
            <input id="catalog-domain" type="text" wire:model="domain" placeholder="blog.example.com"
                class="mt-1 block w-full rounded-md border-zinc-300 shadow-sm dark:border-zinc-600 dark:bg-zinc-700 dark:text-white sm:text-sm"
                autocomplete="off">
            @error('domain') <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
        </div>

        @if (($selected['installer'] ?? '') === 'wordpress')
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="catalog-admin-user" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Admin user</label>
                    <input id="catalog-admin-user" type="text" wire:model="adminUser"
                        class="mt-1 block w-full rounded-md border-zinc-300 shadow-sm dark:border-zinc-600 dark:bg-zinc-700 dark:text-white sm:text-sm"
                        autocomplete="off">
                    @error('adminUser') <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="catalog-admin-email" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Admin email</label>
                    <input id="catalog-admin-email" type="email" wire:model="adminEmail"
                        class="mt-1 block w-full rounded-md border-zinc-300 shadow-sm dark:border-zinc-600 dark:bg-zinc-700 dark:text-white sm:text-sm"
                        autocomplete="off">
                    @error('adminEmail') <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="catalog-admin-password" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Admin password</label>
                    <input id="catalog-admin-password" type="password" wire:model="adminPassword"
                        class="mt-1 block w-full rounded-md border-zinc-300 shadow-sm dark:border-zinc-600 dark:bg-zinc-700 dark:text-white sm:text-sm"
                        autocomplete="new-password">
                    @error('adminPassword') <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                </div>
            </div>
        @endif

        @error('appKey') <p class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror

        @if($appKey !== '' && $source !== '')
            <p class="text-xs text-zinc-500">Source: {{ $source }}</p>
        @endif
        @if($source === 'unknown')
            <p class="text-sm text-red-600 dark:text-red-400">Unknown package.</p>
        @endif

        <button type="submit" @disabled($isSubmitting)
            class="inline-flex items-center rounded-md bg-purple-700 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-purple-800 disabled:opacity-50">
            Install {{ $selected['name'] ?? 'app' }}
        </button>
    </form>
</div>
