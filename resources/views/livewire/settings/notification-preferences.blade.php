<div class="rounded-lg border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
    @if (session('message'))
        <div class="mb-4 rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">
            {{ session('message') }}
        </div>
    @endif

    <p class="text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-1">
        Email notifications
    </p>
    <p class="text-sm text-zinc-500 dark:text-zinc-400 mb-3">
        Choose which failures send you an email. In panel alerts stay on.
    </p>

    <div class="space-y-2">
        <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
            <input type="checkbox" wire:model="cronFailed" class="rounded border-zinc-300 dark:border-zinc-700">
            Cron job failures
        </label>
        <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
            <input type="checkbox" wire:model="deployFailed" class="rounded border-zinc-300 dark:border-zinc-700">
            Deploy failures
        </label>
    </div>

    @error('cronFailed')
        <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
    @enderror
    @error('deployFailed')
        <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
    @enderror

    <div class="flex gap-3 pt-4 border-t border-zinc-200 dark:border-zinc-800 mt-4">
        <button type="button" wire:click="save"
            class="inline-flex items-center gap-2 rounded-lg bg-zinc-950 px-3 py-2 text-sm font-medium text-white hover:bg-zinc-800 dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-200">
            Save email settings
        </button>
    </div>
</div>
