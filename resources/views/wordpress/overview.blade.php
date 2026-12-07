@extends('layouts.app')

@section('title')
    WordPress sites
@endsection

@section('topbar-title')
    WordPress
@endsection

@section('content')
    <div class="space-y-6">
        <x-page-header title="WordPress sites" subtitle="All WordPress installs you can manage, in one place" />

        @if (session('success'))
            <div class="flex items-center gap-3 rounded-lg border border-emerald-200 bg-emerald-50 p-4 dark:border-emerald-700/30 dark:bg-emerald-900/20">
                <i data-lucide="check-circle-2" class="h-5 w-5 shrink-0 text-emerald-600 dark:text-emerald-400"></i>
                <p class="text-sm font-medium text-emerald-800 dark:text-emerald-200">{{ session('success') }}</p>
            </div>
        @endif

        <div class="rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-200 p-5 dark:border-zinc-800">
                <div>
                    <h3 class="text-base font-semibold text-zinc-900 dark:text-white">Installations</h3>
                    <p class="text-sm text-zinc-500 dark:text-zinc-400">{{ $installations->total() }} installation(s)</p>
                </div>
                <form method="GET" action="{{ route('wordpress.overview') }}" class="flex gap-2">
                    <input type="search" name="search" value="{{ $search }}" maxlength="100"
                        placeholder="Site or path"
                        aria-label="Search WordPress installations"
                        class="rounded-lg border border-zinc-200 bg-white px-3 py-2 text-sm outline-none focus:border-purple-700 focus:ring-2 focus:ring-purple-700/20 dark:border-zinc-800 dark:bg-zinc-950 dark:text-white">
                    <button type="submit"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-purple-700 px-3 py-2 text-sm font-medium text-white hover:bg-purple-800 transition-colors">
                        <i data-lucide="search" class="h-4 w-4"></i>
                        Search
                    </button>
                </form>
            </div>

            <div class="p-5">
                @if ($installations->isEmpty())
                    <div class="flex flex-col items-center justify-center py-12 text-center">
                        <span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-zinc-100 dark:bg-zinc-800">
                            <i data-lucide="search-x" class="h-7 w-7 text-zinc-400 dark:text-zinc-500"></i>
                        </span>
                        <h3 class="mt-4 text-sm font-semibold text-zinc-900 dark:text-white">No installations found</h3>
                        <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">Try another site or path.</p>
                    </div>
                @else
                    <div class="overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-800">
                        <table class="min-w-full divide-y divide-zinc-200 dark:divide-zinc-800">
                            <thead class="bg-zinc-50 dark:bg-zinc-900">
                                <tr>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">Site</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">Path</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">Admin user</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">Database</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                                @foreach ($installations as $installation)
                                    <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-800/50 transition-colors">
                                        <td class="whitespace-nowrap px-4 py-3.5 text-sm font-medium text-zinc-900 dark:text-white">
                                            {{ $installation->site?->domain }}
                                        </td>
                                        <td class="px-4 py-3.5 font-mono text-sm text-zinc-700 dark:text-zinc-300">{{ $installation->path }}</td>
                                        <td class="whitespace-nowrap px-4 py-3.5 text-sm text-zinc-500 dark:text-zinc-400">{{ $installation->username }}</td>
                                        <td class="whitespace-nowrap px-4 py-3.5 text-sm text-zinc-500 dark:text-zinc-400">{{ $installation->database?->database_name }}</td>
                                        <td class="whitespace-nowrap px-4 py-3.5 text-right">
                                            <a href="{{ route('site.wordpress', $installation->site_id) }}"
                                                class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold text-purple-700 hover:bg-purple-50 dark:text-purple-300 dark:hover:bg-purple-700/10 transition-colors">
                                                Manage
                                                <i data-lucide="arrow-up-right" class="h-3.5 w-3.5"></i>
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-4">
                        {{ $installations->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
