<div>
@if(count($warnings))
    <section class="overflow-hidden rounded-lg border border-amber-200 bg-amber-50 shadow-sm dark:border-amber-900/50 dark:bg-amber-950/20">
        <div class="flex flex-col gap-3 border-b border-amber-200 p-5 dark:border-amber-900/50 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-amber-900 dark:text-amber-200">Domain expiry warnings</h2>
                <p class="mt-1 text-sm text-amber-800 dark:text-amber-300">Domains that expired or expire in the next 30 days.</p>
            </div>
            <button wire:click="load" wire:loading.attr="disabled"
                class="inline-flex items-center justify-center gap-2 self-start rounded-lg border border-amber-300 bg-white px-3 py-2 text-sm font-medium text-amber-900 hover:bg-amber-100 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200 dark:hover:bg-amber-900 transition-colors">
                <i data-lucide="refresh-cw" class="h-4 w-4"></i>
                Refresh
            </button>
        </div>
        <div class="divide-y divide-amber-200 dark:divide-amber-900/50">
            @foreach($warnings as $warning)
                <div class="flex flex-col gap-2 px-5 py-3 text-sm sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex items-center gap-3">
                        <i data-lucide="calendar-clock" class="h-4 w-4 shrink-0 text-amber-600 dark:text-amber-400"></i>
                        <span class="font-medium text-amber-900 dark:text-amber-100">{{ $warning['domain'] }}</span>
                        <span class="text-amber-800 dark:text-amber-300">
                            @if($warning['is_expired'])
                                Expired
                            @else
                                Expires in {{ $warning['days_remaining'] }} {{ $warning['days_remaining'] === 1 ? 'day' : 'days' }}
                            @endif
                        </span>
                        <span class="text-xs text-amber-700 dark:text-amber-400">{{ $warning['expires_at'] }}</span>
                    </div>
                    <a href="{{ route('domain.show', $warning['domain_id']) }}"
                        class="self-start text-sm font-medium text-amber-900 hover:text-amber-700 dark:text-amber-200 dark:hover:text-amber-100 transition-colors">
                        Manage
                    </a>
                </div>
            @endforeach
        </div>
    </section>
@endif
</div>
