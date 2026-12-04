<div>
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-4">
            <div>
                <div class="text-2xl font-semibold text-zinc-900 dark:text-white">
                    {{ number_format((float) ($timeline['uptime_percent'] ?? 0), 2) }}%
                </div>
                <div class="text-xs text-zinc-500 dark:text-zinc-400">Uptime in this period</div>
            </div>
            <div>
                <div class="text-2xl font-semibold text-zinc-900 dark:text-white">
                    {{ (int) ($timeline['total_outages'] ?? 0) }}
                </div>
                <div class="text-xs text-zinc-500 dark:text-zinc-400">Detected restarts</div>
            </div>
        </div>

        <div class="flex gap-1 rounded-md bg-zinc-100 p-1 dark:bg-zinc-800">
            @foreach ($periods as $period)
                <button
                    type="button"
                    wire:click="$set('days', {{ $period }})"
                    class="rounded px-3 py-1 text-sm font-medium {{ $days === $period ? 'bg-white text-zinc-900 shadow dark:bg-zinc-700 dark:text-white' : 'text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white' }}">
                    {{ $period }} days
                </button>
            @endforeach
        </div>
    </div>

    @php
        $points = collect($timeline['points'] ?? [])->slice(-60)->values()->all();
        $values = array_column($points, 'uptime_seconds');
        $low = $values ? min($values) : 0;
        $high = $values ? max($values) : 0;
        $span = max(1, $high - $low);
        $line = [];
        foreach ($values as $index => $value) {
            $x = count($values) > 1 ? round($index * 300 / (count($values) - 1), 2) : 0;
            $y = round(38 - (($value - $low) / $span) * 34, 2);
            $line[] = $x.','.$y;
        }
    @endphp

    @if (count($points) > 1)
        <svg viewBox="0 0 300 44" class="h-16 w-full" role="img" aria-label="Uptime timeline">
            <line x1="0" y1="38" x2="300" y2="38" stroke="currentColor" class="text-zinc-200 dark:text-zinc-700" stroke-width="1" />
            <polyline points="{{ implode(' ', $line) }}" fill="none" stroke="currentColor" class="text-purple-600 dark:text-purple-400" stroke-width="2" stroke-linejoin="round" />
        </svg>
    @else
        <div class="rounded-md bg-zinc-50 px-4 py-6 text-center text-sm text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400">
            No uptime data yet for this period.
        </div>
    @endif

    @if (! empty($timeline['outages']))
        <div class="mt-4">
            <h4 class="mb-2 text-sm font-semibold text-zinc-900 dark:text-white">Detected restarts</h4>
            <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach (collect($timeline['outages'])->slice(-5) as $outage)
                    <li class="flex items-center justify-between py-2 text-sm">
                        <span class="text-zinc-600 dark:text-zinc-300">
                            {{ str_replace('T', ' ', substr((string) $outage['detected_at'], 0, 16)) }} UTC
                        </span>
                        <span class="text-zinc-500 dark:text-zinc-400">
                            {{ (int) $outage['uptime_before'] }}s to {{ (int) $outage['uptime_after'] }}s
                        </span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
