@extends('layouts.app')

@section('title', 'Conflict handling')

@section('content')
    <div class="mx-auto max-w-4xl space-y-4 p-6">
        <section class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Conflict checks</h3>
            <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">A package conflicts when it is already installed or when an installed module requires a different version.</p>
        </section>

        <section class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Tools</h3>
            <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-zinc-600 dark:text-zinc-400">
                <li>Use Check conflicts on a package card.</li>
                <li>Use GET /api/modules/conflicts/{package}.</li>
                <li>Run module:check-conflicts or module:doctor.</li>
            </ul>
        </section>
    </div>
@endsection
