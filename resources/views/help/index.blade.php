@extends('layouts.app')

@section('title', 'Help center')

@section('content')
    <div class="mx-auto max-w-4xl space-y-4 p-6">
        <section class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Getting started</h3>
            <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">Install an app from the app store, check compatibility, and review conflicts before install.</p>
        </section>

        <section class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Compatibility checks</h3>
            <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">Compatibility checks cover panel version, PHP, operating system, architecture, extensions, database, disk, memory and installed conflicts.</p>
        </section>

        <section class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Manifest validation</h3>
            <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">Use module:validate-manifest or module:scaffold to prepare and check a module manifest.</p>
        </section>

        <section class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Frequently asked questions</h3>
            <div class="mt-2 space-y-2 text-sm text-zinc-600 dark:text-zinc-400">
                <p><strong>How do I check compatibility?</strong> Open a package card and use Check compatibility.</p>
                <p><strong>How do I validate a manifest?</strong> Run module:validate-manifest with a JSON file.</p>
                <p><strong>How do I scaffold a manifest?</strong> Run module:scaffold with a package name.</p>
            </div>
        </section>
    </div>
@endsection
