@extends('layouts.app')

@section('title', 'Developer portal')

@section('content')
    <div class="mx-auto max-w-4xl space-y-4 p-6">
        <section class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Developer portal</h3>
            <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-zinc-600 dark:text-zinc-400">
                <li>Register and submit packages.</li>
                <li>Use test licenses and local development tools.</li>
                <li>Validate manifests and check compatibility.</li>
                <li>Track stats and handle feedback.</li>
            </ul>
        </section>

        <section class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Developer tools</h3>
            <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">Use module:scaffold, module:validate-manifest, module:doctor, module:check-conflicts and module:catalog-stats.</p>
        </section>
    </div>
@endsection
