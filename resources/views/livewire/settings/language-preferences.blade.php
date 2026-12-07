<div class="rounded-lg border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
    @if (session('message'))
        <div class="mb-4 rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">
            {{ session('message') }}
        </div>
    @endif

    <label for="locale" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-1">
        {{ __('preferences.language') }}
    </label>
    <p class="text-sm text-zinc-500 dark:text-zinc-400 mb-3">
        {{ __('preferences.language_help') }}
    </p>

    <select wire:model="locale" id="locale"
        class="h-10 w-full max-w-md rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 focus:ring-2 focus:ring-purple-700/20 dark:border-zinc-800 dark:bg-zinc-950 dark:text-white">
        @foreach ($locales as $identifier => $label)
            <option value="{{ $identifier }}">{{ $label }}</option>
        @endforeach
    </select>

    @error('locale')
        <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
    @enderror

    <div class="flex gap-3 pt-4 border-t border-zinc-200 dark:border-zinc-800 mt-4">
        <button type="button" wire:click="save"
            class="inline-flex items-center gap-2 rounded-lg bg-zinc-950 px-3 py-2 text-sm font-medium text-white hover:bg-zinc-800 dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-200">
            {{ __('preferences.save_language') }}
        </button>
    </div>
</div>
