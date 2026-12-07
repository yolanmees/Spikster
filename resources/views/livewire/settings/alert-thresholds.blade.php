<div class="mt-6 rounded-lg border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
    <div class="mb-4 flex items-center gap-2">
        <svg class="h-5 w-5 text-zinc-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4a2 2 0 00-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
        </svg>
        <h3 class="text-base font-semibold text-zinc-900 dark:text-white">Alert thresholds</h3>
    </div>

    <p class="mb-5 text-sm text-zinc-600 dark:text-zinc-400">
        Alerts start at the warning value and turn critical at the critical value.
        Leave the values from config/monitoring.php as they are to keep the defaults.
    </p>

    @if (session('message'))
        <x-alert type="success">{{ session('message') }}</x-alert>
    @endif

    <form wire:submit="save" class="space-y-6">
        @foreach (['cpu' => 'CPU', 'memory' => 'Memory', 'disk' => 'Disk'] as $key => $label)
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="{{ $key }}Warning"
                        class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-1">{{ $label }} warning (%)</label>
                    <input wire:model="{{ $key }}Warning" id="{{ $key }}Warning" type="number" min="1" max="99"
                        class="h-10 w-full rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none dark:border-zinc-800 dark:bg-zinc-950 dark:text-zinc-200" />
                    @error($key.'Warning') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label for="{{ $key }}Critical"
                        class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-1">{{ $label }} critical (%)</label>
                    <input wire:model="{{ $key }}Critical" id="{{ $key }}Critical" type="number" min="2" max="100"
                        class="h-10 w-full rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none dark:border-zinc-800 dark:bg-zinc-950 dark:text-zinc-200" />
                    @error($key.'Critical') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                </div>
            </div>
        @endforeach

        <div>
            <x-primary-button type="submit">Save thresholds</x-primary-button>
        </div>
    </form>
</div>
