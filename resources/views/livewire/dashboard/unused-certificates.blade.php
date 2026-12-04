<div>
@if(count($certificates))
    <section class="overflow-hidden rounded-lg border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
        <div class="flex flex-col gap-3 border-b border-zinc-200 p-5 dark:border-zinc-800 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-zinc-900 dark:text-white">Unused certificates</h2>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Certificate folders with no site or alias in the panel. Nothing is removed here.</p>
            </div>
            <button wire:click="load" wire:loading.attr="disabled"
                class="inline-flex items-center justify-center gap-2 self-start rounded-lg border border-zinc-200 bg-white px-3 py-2 text-sm font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200 dark:hover:bg-zinc-700 transition-colors">
                <i data-lucide="refresh-cw" class="h-4 w-4"></i>
                Refresh
            </button>
        </div>
        <ul class="divide-y divide-zinc-200 dark:divide-zinc-800">
            @foreach($certificates as $certificate)
                <li class="flex items-center gap-3 px-5 py-3 text-sm">
                    <i data-lucide="file-lock-2" class="h-4 w-4 shrink-0 text-zinc-400"></i>
                    <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $certificate['domain'] }}</span>
                    <code class="ml-auto truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $certificate['path'] }}</code>
                </li>
            @endforeach
        </ul>
    </section>
@endif
</div>
