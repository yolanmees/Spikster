<div class="relative" @click.away="$wire.clear()">
    <div class="flex h-9 w-40 items-center gap-2 rounded-lg border border-zinc-200 bg-white px-3 text-sm shadow-sm dark:border-zinc-800 dark:bg-zinc-900 md:w-56">
        <i data-lucide="search" class="w-4 h-4 shrink-0 text-zinc-500 dark:text-zinc-400"></i>
        <input type="search" wire:model.live.debounce.200ms="query" wire:keydown.escape="clear"
            placeholder="Search"
            aria-label="Search"
            class="w-full min-w-0 bg-transparent text-zinc-900 outline-none placeholder:text-zinc-500 dark:text-zinc-100" />
    </div>

    @if ($searched)
        <div class="absolute right-0 z-50 mt-2 max-h-96 w-96 overflow-y-auto rounded-xl border border-zinc-200 bg-white p-2 shadow-xl dark:border-zinc-800 dark:bg-zinc-900">
            @php
                $groups = [
                    'sites' => 'Sites',
                    'domains' => 'Domains',
                    'mailboxes' => 'Mailboxes',
                    'servers' => 'Servers',
                ];
                $found = array_sum(array_map('count', $results));
            @endphp

            @if ($found === 0)
                <p class="px-3 py-4 text-sm text-zinc-500 dark:text-zinc-400">No results for this search.</p>
            @else
                @foreach ($groups as $key => $title)
                    @if ($results[$key])
                        <p class="px-3 pb-1 pt-2 text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ $title }}</p>
                        @foreach ($results[$key] as $result)
                            <a href="{{ $result['url'] }}" wire:navigate
                                class="flex items-center justify-between gap-3 rounded-lg px-3 py-2 text-sm hover:bg-zinc-100 dark:hover:bg-zinc-800">
                                <span class="truncate font-medium text-zinc-900 dark:text-zinc-100">{{ $result['label'] }}</span>
                                <span class="truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $result['detail'] }}</span>
                            </a>
                        @endforeach
                    @endif
                @endforeach
            @endif
        </div>
    @endif
</div>
