@extends('layouts.app')

@section('title', 'Migration dry run')

@section('content')
    <div class="space-y-6">
        <x-page-header title="Migration dry run" subtitle="{{ ucfirst($preview['source']) }} export: {{ $preview['filename'] }}">
            <x-slot name="actions">
                <x-back-button :href="route('migration.import.show')" label="New upload" />
            </x-slot>
        </x-page-header>

        <x-card size="lg" dark="false">
            <x-slot name="header">
                What would be imported
            </x-slot>

            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <x-stat-card label="Sites" :value="(string) $preview['breakdown']['sites']" />
                <x-stat-card label="Databases" :value="(string) $preview['breakdown']['databases']" />
                <x-stat-card label="DNS records" :value="(string) $preview['breakdown']['dns_records']" />
                <x-stat-card label="Mailboxes" :value="(string) $preview['breakdown']['mailboxes']" />
            </div>

            <p class="mt-4 text-sm text-zinc-600 dark:text-zinc-400">
                Estimated items to import: <span class="font-semibold">{{ $preview['estimated_imports'] }}</span>. Nothing has been changed yet.
            </p>

            @if (! empty($preview['export_file']))
                <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
                    Export in backup: <span class="font-semibold">{{ $preview['export_file'] }}</span>.
                    @if ($preview['other_files'] !== [])
                        Other backup parts are not imported: {{ implode(', ', $preview['other_files']) }}.
                    @endif
                </p>
            @endif

            @if ($preview['domain_conflicts'] !== [] || $preview['dns_conflicts'] !== [])
                <div class="mt-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800 dark:border-red-800 dark:bg-red-900/20 dark:text-red-300">
                    <p class="font-semibold">Conflicts found. The import is blocked.</p>
                    @foreach ($preview['domain_conflicts'] as $domain)
                        <p>Domain already exists: {{ $domain }}</p>
                    @endforeach
                    @foreach ($preview['dns_conflicts'] as $conflict)
                        <p>{{ $conflict }}</p>
                    @endforeach
                </div>
            @else
                <div class="mt-4 rounded-lg border border-green-200 bg-green-50 px-3 py-2 text-sm text-green-800 dark:border-green-800 dark:bg-green-900/20 dark:text-green-300">
                    No conflicts found. You can run this import.
                </div>

                <form method="POST" action="{{ route('migration.import.store') }}" class="mt-4" x-data="{ confirmed: false }">
                    @csrf
                    <input type="hidden" name="token" value="{{ $preview['token'] }}">
                    <label class="mb-4 flex items-start gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                        <input type="checkbox" x-model="confirmed" class="mt-0.5 h-4 w-4 rounded border-zinc-300">
                        I checked the list above and want to import this export now.
                    </label>
                    <button type="submit" x-bind:disabled="!confirmed"
                        class="inline-flex items-center justify-center rounded-lg bg-zinc-950 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-zinc-100 dark:text-zinc-950 dark:hover:bg-zinc-200">
                        Run import
                    </button>
                </form>
            @endif
        </x-card>
    </div>
@endsection
