@extends('layouts.app')

@section('title', 'Restore migration backup')

@section('content')
    <div class="space-y-6">
        <x-page-header title="Choose what to restore" subtitle="{{ $preview['filename'] }}">
            <x-slot name="actions">
                <x-back-button :href="route('migration.restore.show')" label="New upload" />
            </x-slot>
        </x-page-header>

        <x-card size="lg" dark="false">
            <x-slot name="header">
                Backup parts and target
            </x-slot>

            <p class="mb-4 text-sm text-zinc-600 dark:text-zinc-400">
                Export in backup: <span class="font-semibold">{{ $preview['export_file'] }}</span>. Pick at least one part below. The restore runs on a site you manage on this server or another managed server. Nothing is changed until you confirm.
            </p>

            <form method="POST" action="{{ route('migration.restore.store') }}" class="space-y-4" x-data="{ confirmRestore: false }">
                @csrf
                <input type="hidden" name="token" value="{{ $preview['token'] }}">

                <div>
                    <label for="target_site_id" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Target site</label>
                    <select id="target_site_id" name="target_site_id" required
                        class="mt-1 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
                        @foreach ($targets as $target)
                            <option value="{{ $target->site_id }}">
                                {{ $target->domain }}@if ($target->server && ! $target->server->isDefault()) ({{ $target->server->name }})@endif
                            </option>
                        @endforeach
                    </select>
                    @if ($targets->isEmpty())
                        <p class="mt-1 text-xs text-amber-600 dark:text-amber-400">No site on the default server can be restored to. Create a site first.</p>
                    @endif
                </div>

                <fieldset class="space-y-2">
                    <legend class="text-sm font-medium text-zinc-700 dark:text-zinc-300">Parts to restore</legend>
                    <label class="flex items-start gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                        <input type="checkbox" name="restore_files" value="1" @disabled(! $preview['files'])
                            class="mt-0.5 h-4 w-4 rounded border-zinc-300">
                        <span>Site files (files.tar.gz) @if (! $preview['files'])<span class="text-amber-600 dark:text-amber-400">not in this backup</span>@endif</span>
                    </label>
                    <label class="flex items-start gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                        <input type="checkbox" name="restore_database" value="1" @disabled(! $preview['database'])
                            class="mt-0.5 h-4 w-4 rounded border-zinc-300">
                        <span>Database (database.sql.gz) @if (! $preview['database'])<span class="text-amber-600 dark:text-amber-400">not in this backup</span>@endif</span>
                    </label>
                </fieldset>

                @if ($errors->any())
                    <div class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800 dark:border-red-800 dark:bg-red-900/20 dark:text-red-300">
                        @foreach ($errors->all() as $error)
                            <p>{{ $error }}</p>
                        @endforeach
                    </div>
                @endif

                <label class="flex items-start gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                    <input type="checkbox" name="confirm" value="1" x-model="confirmRestore" class="mt-0.5 h-4 w-4 rounded border-zinc-300">
                    I checked the target and parts. Overwrite them in the target site now.
                </label>
                <button type="submit" x-bind:disabled="!confirmRestore"
                    class="inline-flex items-center justify-center rounded-lg bg-zinc-950 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-zinc-100 dark:text-zinc-950 dark:hover:bg-zinc-200">
                    Run restore
                </button>
            </form>
        </x-card>
    </div>
@endsection
