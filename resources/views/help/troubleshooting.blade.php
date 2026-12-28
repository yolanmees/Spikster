@extends('layouts.app')

@section('title', 'Troubleshooting')

@section('content')
    <div class="mx-auto max-w-4xl space-y-4 p-6">
        <section class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Package does not install</h3>
            <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">Run the compatibility check, conflict check and manifest validator before install.</p>
        </section>

        <section class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Manifest errors</h3>
            <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">Fix required fields and semantic version errors shown by module:validate-manifest.</p>
        </section>

        <section class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Installed conflicts</h3>
            <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">Check installed module and dependency version conflicts with module:check-conflicts or module:doctor.</p>
        </section>
    </div>
@endsection
