@extends('layouts.app')

@section('title')
    Search Logs
@endsection

@section('content')
    <x-page-header title="Search Logs" :subtitle="'Server: ' . $server->name . ' (' . $server->ip . ')'"
        :back="route('logs.index', $server->server_id)" backLabel="Back to logs">
        <x-slot name="actions">
            <x-action-button :href="route('logs.index', $server->server_id)">Log files</x-action-button>
        </x-slot>
    </x-page-header>

    <x-card size="lg" dark="false">
        <x-slot name="header">
            Find a domain name, an IP address or any other text in all application and server logs.
        </x-slot>

        <form method="GET" action="{{ route('logs.search', $server->server_id) }}" class="flex flex-col gap-3 sm:flex-row">
            <input type="text" name="term" value="{{ $term }}" maxlength="100" required autofocus
                placeholder="Domain name, IP address or other text"
                class="w-full px-4 py-2.5 rounded-lg border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-purple-700 focus:border-transparent">
            <button type="submit"
                class="px-5 py-2.5 bg-purple-700 hover:bg-purple-800 text-white font-semibold rounded-lg transition-colors">
                Search
            </button>
        </form>

        @if ($error)
            <p class="mt-4 text-sm text-red-600 dark:text-red-400">{{ $error }}</p>
        @endif
    </x-card>

    @if ($term !== '' && ! $error)
        <div class="mt-6">
            <x-card size="lg" dark="false">
                <x-slot name="header">
                    Matches for <span class="font-mono">{{ $term }}</span>
                    <span class="ml-auto text-xs text-gray-500 dark:text-gray-400">
                        {{ count($results['matches'] ?? []) }} lines
                        @if (! empty($results['truncated']))
                            (first {{ \App\Services\LogSearchService::MAX_RESULTS }} only)
                        @endif
                    </span>
                </x-slot>

                @forelse ($results['matches'] ?? [] as $match)
                    <div class="border-b border-gray-200 dark:border-gray-700 py-2 last:border-0">
                        <div class="flex flex-wrap gap-2 text-xs text-gray-500 dark:text-gray-400 mb-1">
                            <span class="font-mono">{{ $match['log'] }}</span>
                            <span>line {{ $match['line'] }}</span>
                            @if (str_contains(strtolower($match['content']), strtolower($term)))
                                <span class="text-purple-700 dark:text-purple-400">match</span>
                            @endif
                        </div>
                        <code class="block whitespace-pre-wrap break-all text-sm text-gray-900 dark:text-gray-100">{{ $match['content'] }}</code>
                    </div>
                @empty
                    <p class="py-8 text-center text-gray-500 dark:text-gray-400">No matching log lines found.</p>
                @endforelse
            </x-card>
        </div>
    @endif
@endsection
