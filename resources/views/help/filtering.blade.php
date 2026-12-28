@extends('layouts.app')

@section('title', 'Filtering guide')

@section('content')
    <div class="mx-auto max-w-4xl space-y-4 p-6">
        <section class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Available filters</h3>
            <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-zinc-600 dark:text-zinc-400">
                <li>Search by name, author or tag.</li>
                <li>Filter by category, license, rating, PHP version and database.</li>
                <li>Filter by verified, free, open source and paid packages.</li>
                <li>Filter by compatibility with this server.</li>
            </ul>
        </section>

        <section class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Saved filters</h3>
            <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">Save and reuse filter sets from the app store toolbar.</p>
        </section>
    </div>
@endsection
