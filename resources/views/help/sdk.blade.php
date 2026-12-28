@extends('layouts.app')

@section('title', 'SDK and developer tools')

@section('content')
    <div class="mx-auto max-w-4xl space-y-4 p-6">
        <section class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Manifest commands</h3>
            <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-zinc-600 dark:text-zinc-400">
                <li><code>php artisan module:scaffold my-app</code> creates a starter manifest.</li>
                <li><code>php artisan module:validate-manifest manifest.json</code> checks required fields and semantic version.</li>
                <li><code>php artisan module:doctor my-app</code> runs compatibility and conflict checks.</li>
                <li><code>php artisan module:check-conflicts my-app</code> reports installed and dependency conflicts.</li>
            </ul>
        </section>

        <section class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">API endpoints</h3>
            <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">Compatibility, manifest validation and conflict checks are available through the modules API.</p>
        </section>
    </div>
@endsection
