@extends('layouts.app')

@section('title', 'Automatic configuration')

@section('content')
    <div class="mx-auto max-w-4xl space-y-4 p-6">
        <section class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Automatic configuration</h3>
            <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-zinc-600 dark:text-zinc-400">
                <li>Domain and DNS records are prepared for the app.</li>
                <li>SSL, web server and database settings are configured.</li>
                <li>Cron jobs, caching and backups are enabled where supported.</li>
            </ul>
        </section>

        <section class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Developer tools</h3>
            <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">Use module:doctor and module:check-conflicts before install.</p>
        </section>
    </div>
@endsection
