@extends('layouts.app')

@section('title', 'Compatibility guide')

@section('content')
    <div class="mx-auto max-w-4xl space-y-4 p-6">
        <section class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Compatibility checks</h3>
            <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-zinc-600 dark:text-zinc-400">
                <li>Panel version must match the package range.</li>
                <li>PHP version must be high enough.</li>
                <li>Operating system, architecture and extensions are checked.</li>
                <li>Database, disk space and PHP memory are checked where declared.</li>
                <li>An already installed package is reported as a conflict.</li>
            </ul>
        </section>

        <section class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">What to do next</h3>
            <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">Use Check compatibility and Check conflicts on a package card. Run module:doctor or the compatibility API for the same result.</p>
        </section>
    </div>
@endsection
