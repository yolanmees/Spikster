@extends('layouts.app')

@section('title', 'Installation wizard')

@section('content')
    <div class="mx-auto max-w-4xl space-y-4 p-6">
        <section class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Install wizard steps</h3>
            <ol class="mt-2 list-decimal space-y-1 pl-5 text-sm text-zinc-600 dark:text-zinc-400">
                <li>Choose an app and version.</li>
                <li>Check compatibility and conflicts.</li>
                <li>Select domain and database.</li>
                <li>Configure SMTP, plugins and sample content.</li>
                <li>Review automatic configuration and backups.</li>
            </ol>
        </section>

        <section class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Developer tools</h3>
            <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">Use module:scaffold, module:validate-manifest, module:doctor and module:check-conflicts before publishing.</p>
        </section>
    </div>
@endsection
