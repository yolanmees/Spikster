@extends('layouts.app')

@section('title', 'Reviews and ratings')

@section('content')
    <div class="mx-auto max-w-4xl space-y-4 p-6">
        <section class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Reviews and ratings</h3>
            <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-zinc-600 dark:text-zinc-400">
                <li>Public reviews show package feedback and ratings.</li>
                <li>Verified buyer badges come from the private shop.</li>
                <li>Developers can answer reviews and handle feedback.</li>
                <li>Security reports stay private.</li>
            </ul>
        </section>

        <section class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Developer tools</h3>
            <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">Use module:doctor and module:check-conflicts before publishing updates.</p>
        </section>
    </div>
@endsection
