<section class="rounded-lg border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <p class="text-xs font-medium uppercase tracking-wide text-purple-700 dark:text-purple-400">{{ $summary['label'] }} dashboard</p>
            <h2 class="mt-1 text-base font-semibold text-zinc-900 dark:text-white">Your overview</h2>
        </div>
        <div class="flex flex-wrap gap-4 text-sm">
            <span class="text-zinc-500 dark:text-zinc-400">Sites <strong class="ml-1 text-zinc-900 dark:text-white">{{ $summary['sites'] }}</strong></span>
            <span class="text-zinc-500 dark:text-zinc-400">Servers <strong class="ml-1 text-zinc-900 dark:text-white">{{ $summary['servers'] }}</strong></span>
            @if($summary['clients'])
                <span class="text-zinc-500 dark:text-zinc-400">Customers <strong class="ml-1 text-zinc-900 dark:text-white">{{ $summary['clients'] }}</strong></span>
            @endif
        </div>
    </div>
    @if($summary['links'])
        <div class="mt-4 flex flex-wrap gap-2 border-t border-zinc-100 pt-4 dark:border-zinc-800">
            @foreach($summary['links'] as $link)
                <a href="{{ $link['url'] }}" class="rounded-lg border border-zinc-200 px-3 py-1.5 text-sm text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-800">{{ $link['label'] }}</a>
            @endforeach
        </div>
    @endif
</section>
