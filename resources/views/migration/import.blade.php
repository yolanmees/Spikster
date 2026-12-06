@extends('layouts.app')

@section('title', 'Import migration')

@section('content')
    <div class="space-y-6">
        <x-page-header title="Import migration" subtitle="Upload a Plesk, cPanel or DirectAdmin export">
            <x-slot name="actions">
                <a href="{{ route('migration.resync.show') }}" wire:navigate
                    class="inline-flex items-center justify-center rounded-lg border border-zinc-200 bg-white px-4 py-2 text-sm font-medium text-zinc-900 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100 dark:hover:bg-zinc-800">
                    Resync migration data
                </a>
                <a href="{{ route('migration.restore.show') }}" wire:navigate
                    class="inline-flex items-center justify-center rounded-lg border border-zinc-200 bg-white px-4 py-2 text-sm font-medium text-zinc-900 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100 dark:hover:bg-zinc-800">
                    Restore migration backup
                </a>
                <x-back-button :href="route('site.list')" label="Back to Sites" />
            </x-slot>
        </x-page-header>

        <x-card size="lg" dark="false">
            <x-slot name="header">
                Upload and dry run
            </x-slot>

            <p class="mb-4 text-sm text-zinc-600 dark:text-zinc-400">
                Pick the source of your export and upload a JSON file or a tar.gz backup with a migration JSON export inside. The dry run shows what would be imported. Nothing is changed until you confirm on the next page.
            </p>

            @if ($errors->any())
                <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800 dark:border-red-800 dark:bg-red-900/20 dark:text-red-300">
                    @foreach ($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            @endif

            <form method="POST" action="{{ route('migration.import.preview') }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <div>
                    <label for="source" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Export source</label>
                    <select id="source" name="source" class="mt-1 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
                        <option value="plesk">Plesk</option>
                        <option value="cpanel">cPanel</option>
                        <option value="directadmin">DirectAdmin</option>
                    </select>
                </div>
                <div>
                    <label for="file" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">JSON export or backup archive</label>
                    <input id="file" type="file" name="file" accept=".json,.tar.gz,.tgz,application/json,application/gzip"
                        class="mt-1 block w-full text-sm text-zinc-700 dark:text-zinc-300">
                    <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">JSON up to 2 MB. Backup archives up to 20 MB.</p>
                </div>
                <x-primary-button type="submit">Run dry run</x-primary-button>
            </form>
        </x-card>
    </div>
@endsection
