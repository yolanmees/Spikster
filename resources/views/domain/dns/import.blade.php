@extends('layouts.app')

@section('title')
    Import BIND Zone - {{ $domain->domain }}
@endsection

@section('content')
    <div class="mx-auto max-w-4xl space-y-6">
        <x-page-header title="Import BIND Zone" subtitle="Import records from a BIND zone file into {{ $domain->domain }}" size="section">
            <x-slot name="actions">
                <x-back-button :href="route('domain.show', $domain->domain_id)" label="Back to DNS Records" />
            </x-slot>
        </x-page-header>

        <x-flash-messages />

        <div class="rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
            <form method="POST" action="{{ route('domain.dns.import.preview', $domain->domain_id) }}" class="space-y-5 p-6">
                @csrf

                <div>
                    <label for="zone_text" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Zone file contents</label>
                    <textarea id="zone_text" name="zone_text" rows="14" required
                        class="mt-1.5 block w-full rounded-lg border border-zinc-200 bg-white px-3 py-2.5 font-mono text-sm outline-none focus:border-purple-700 focus:ring-2 focus:ring-purple-700/20 dark:border-zinc-800 dark:bg-zinc-950 dark:text-white"
                        placeholder="$TTL 86400&#10;@ IN SOA ns1.example.com. hostmaster.example.com. ( 2026120301 3600 1800 604800 86400 )&#10;@ IN A 192.0.2.10&#10;www IN CNAME example.com.">{{ old('zone_text', $input) }}</textarea>
                    <p class="mt-1 text-xs text-zinc-400">Preview first. Records that already exist are reported as conflicts and are not imported.</p>
                    @error('zone_text')
                        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex items-center justify-end">
                    <button type="submit"
                        class="inline-flex items-center justify-center gap-2 rounded-lg bg-purple-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-purple-800 transition-colors">
                        <i data-lucide="eye" class="h-4 w-4"></i>
                        Preview Import
                    </button>
                </div>
            </form>
        </div>

        @if ($preview)
            <div class="rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex flex-col gap-4 border-b border-zinc-200 p-5 dark:border-zinc-800 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-base font-semibold text-zinc-900 dark:text-white">Import preview</h2>
                        <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                            {{ count($preview['records']) }} records found
                            @if ($preview['default_ttl'] !== null)
                                with default TTL {{ $preview['default_ttl'] }} seconds
                            @endif
                        </p>
                    </div>
                    @if ($preview['soa'])
                        <span class="inline-flex items-center self-start rounded-full bg-sky-100 px-2.5 py-0.5 text-xs font-medium text-sky-700 dark:bg-sky-700/15 dark:text-sky-300">SOA found</span>
                    @endif
                </div>

                @if (count($preview['conflicts']) > 0)
                    <div class="border-b border-amber-200 bg-amber-50 p-4 dark:border-amber-700/30 dark:bg-amber-900/20">
                        <p class="text-sm font-semibold text-amber-800 dark:text-amber-200">Conflicts found</p>
                        <ul class="mt-2 list-inside list-disc space-y-1 text-sm text-amber-700 dark:text-amber-300">
                            @foreach ($preview['conflicts'] as $conflict)
                                <li>{{ $conflict }}</li>
                            @endforeach
                        </ul>
                        <p class="mt-2 text-xs text-amber-700 dark:text-amber-300">Remove these lines or import will stop at the first conflict.</p>
                    </div>
                @endif

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-zinc-200 dark:divide-zinc-800">
                        <thead class="bg-zinc-50 dark:bg-zinc-900">
                            <tr>
                                <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">Name</th>
                                <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">Type</th>
                                <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">Value</th>
                                <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">TTL</th>
                                <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">Priority</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                            @foreach ($preview['records'] as $record)
                                <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-800/50 transition-colors">
                                    <td class="whitespace-nowrap px-5 py-3.5 font-mono text-sm text-zinc-900 dark:text-white">{{ $record['name'] }}</td>
                                    <td class="whitespace-nowrap px-5 py-3.5 text-sm text-zinc-500 dark:text-zinc-400">{{ $record['type'] }}</td>
                                    <td class="max-w-xs break-all px-5 py-3.5 font-mono text-sm text-zinc-500 dark:text-zinc-300">{{ $record['value'] }}</td>
                                    <td class="whitespace-nowrap px-5 py-3.5 text-sm text-zinc-500 dark:text-zinc-400">{{ $record['ttl'] ?? $preview['default_ttl'] ?? 3600 }}s</td>
                                    <td class="whitespace-nowrap px-5 py-3.5 text-sm text-zinc-500 dark:text-zinc-400">{{ $record['priority'] ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="flex items-center justify-end gap-3 border-t border-zinc-200 p-5 dark:border-zinc-800">
                    <button type="button" onclick="history.back()"
                        class="inline-flex items-center justify-center rounded-lg border border-zinc-200 px-4 py-2.5 text-sm font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-800 transition-colors">
                        Back
                    </button>
                    <form method="POST" action="{{ route('domain.dns.import.store', $domain->domain_id) }}">
                        @csrf
                        <input type="hidden" name="zone_text" value="{{ old('zone_text', $input) }}">
                        <button type="submit"
                            class="inline-flex items-center justify-center gap-2 rounded-lg bg-purple-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-purple-800 transition-colors">
                            <i data-lucide="upload" class="h-4 w-4"></i>
                            Import {{ count($preview['records']) }} Records
                        </button>
                    </form>
                </div>
            </div>
        @endif
    </div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function() {
        if (window.lucide) lucide.createIcons();
    });
</script>
@endpush
