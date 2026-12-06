@extends('layouts.app')

@section('title', 'Restore migration backup')

@section('content')
    <div class="space-y-6">
        <x-page-header title="Restore migration backup" subtitle="Put backup files or a database back on a site">
            <x-slot name="actions">
                <a href="{{ route('migration.import.show') }}" wire:navigate
                    class="inline-flex items-center justify-center rounded-lg border border-zinc-200 bg-white px-4 py-2 text-sm font-medium text-zinc-900 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100 dark:hover:bg-zinc-800">
                    Import migration
                </a>
                <x-back-button :href="route('site.list')" label="Back to Sites" />
            </x-slot>
        </x-page-header>

        <x-card size="lg" dark="false">
            <x-slot name="header">
                Upload a migration backup
            </x-slot>

            <p class="mb-4 text-sm text-zinc-600 dark:text-zinc-400">
                Upload a tar.gz migration backup. The next page shows which parts are inside. You pick the parts and the target site there. Nothing is changed until you confirm.
            </p>

            @if ($errors->any())
                <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800 dark:border-red-800 dark:bg-red-900/20 dark:text-red-300">
                    @foreach ($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            @endif

            <form method="POST" action="{{ route('migration.restore.preview') }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <div>
                    <label for="file" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Backup archive</label>
                    <input id="file" type="file" name="file" accept=".tar.gz,.tgz,application/gzip"
                        class="mt-1 block w-full text-sm text-zinc-700 dark:text-zinc-300">
                    <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">A tar.gz backup with a migration JSON export, up to 20 MB.</p>
                </div>
                <x-primary-button type="submit">Check backup</x-primary-button>
            </form>
        </x-card>
    </div>
@endsection
