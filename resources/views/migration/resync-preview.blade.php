@extends('layouts.app')

@section('title', 'Resync dry run')

@section('content')
    <div class="space-y-6">
        <x-page-header title="Resync dry run" subtitle="{{ ucfirst($preview['source']) }} export: {{ $preview['filename'] }}">
            <x-slot name="actions">
                <x-back-button :href="route('migration.resync.show')" label="New upload" />
            </x-slot>
        </x-page-header>

        <x-card size="lg" dark="false">
            <x-slot name="header">
                What would be resynced
            </x-slot>

            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <x-stat-card label="Databases created" :value="(string) $preview['breakdown']['databases_created']" />
                <x-stat-card label="Databases updated" :value="(string) $preview['breakdown']['databases_updated']" />
                <x-stat-card label="Mailboxes created" :value="(string) $preview['breakdown']['mailboxes_created']" />
                <x-stat-card label="Mailboxes updated" :value="(string) $preview['breakdown']['mailboxes_updated']" />
            </div>

            <p class="mt-4 text-sm text-zinc-600 dark:text-zinc-400">
                Estimated changes: <span class="font-semibold">{{ $preview['estimated_changes'] }}</span>. Nothing has been changed yet.
            </p>

            @if (! empty($preview['export_file']))
                <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
                    Export in backup: <span class="font-semibold">{{ $preview['export_file'] }}</span>.
                    @if ($preview['other_files'] !== [])
                        Other backup parts are not used: {{ implode(', ', $preview['other_files']) }}.
                    @endif
                </p>
            @endif

            @if ($preview['skipped'] !== [])
                <div class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-900/20 dark:text-amber-300">
                    <p class="font-semibold">Some items will be skipped.</p>
                    @foreach ($preview['skipped'] as $reason)
                        <p>{{ $reason }}</p>
                    @endforeach
                </div>
            @endif

            <div class="mt-4 rounded-lg border border-green-200 bg-green-50 px-3 py-2 text-sm text-green-800 dark:border-green-800 dark:bg-green-900/20 dark:text-green-300">
                No sites or DNS records are changed by a resync. You can confirm this resync.
            </div>

            <form method="POST" action="{{ route('migration.resync.store') }}" class="mt-4" x-data="{ confirmed: false }">
                @csrf
                <input type="hidden" name="token" value="{{ $preview['token'] }}">
                <label class="mb-4 flex items-start gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                    <input type="checkbox" x-model="confirmed" class="mt-0.5 h-4 w-4 rounded border-zinc-300">
                    I checked the list above and want to resync these databases and mailboxes now.
                </label>
                <button type="submit" x-bind:disabled="!confirmed"
                    class="inline-flex items-center justify-center rounded-lg bg-zinc-950 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-zinc-100 dark:text-zinc-950 dark:hover:bg-zinc-200">
                    Run resync
                </button>
            </form>
        </x-card>
    </div>
@endsection
