@extends('layouts.app')

@section('title', 'Keyboard shortcuts')

@section('content')
    <div class="mx-auto max-w-4xl space-y-4 p-6">
        <section class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">App store shortcuts</h3>
            <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-zinc-600 dark:text-zinc-400">
                <li>Use the search box to find packages by name, author or tag.</li>
                <li>Use saved filters to reuse common filter sets.</li>
                <li>Use compatible only to hide packages that do not match this server.</li>
                <li>Use verified only, free only, open source only and paid only for quick license checks.</li>
            </ul>
        </section>

        <section class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Developer tools</h3>
            <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">Run module:doctor, module:check-conflicts and module:catalog-stats from the terminal.</p>
        </section>
    </div>
@endsection
