@extends('layouts.app')

@section('title')
    Import SQL preview
@endsection

@section('content')
    <x-card size="lg" dark="false">
        <x-slot name="header">
            SQL import preview
        </x-slot>

        <p class="text-sm text-gray-600 dark:text-gray-400 mb-4">
            Database: <span class="font-semibold">{{ $database->database_name }}</span><br>
            File: <span class="font-semibold">{{ $preview['filename'] }}</span>
            ({{ round($preview['size'] / 1024, 1) }} KB,
            {{ $preview['statement_count'] }} statements)
        </p>

        @if ($preview['conflicts'])
            <div class="mb-4 p-4 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg">
                <p class="text-sm text-red-800 dark:text-red-200 font-semibold">
                    These tables already exist. Nothing was changed.
                </p>
                <ul class="mt-2 list-disc list-inside text-sm text-red-800 dark:text-red-200">
                    @foreach ($preview['conflicts'] as $table)
                        <li>{{ $table }}</li>
                    @endforeach
                </ul>
            </div>
        @else
            <div class="mb-4 p-4 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 rounded-lg">
                <p class="text-sm text-green-800 dark:text-green-200">
                    No table conflicts found. The import will run only in this database.
                </p>
            </div>
        @endif

        @if ($preview['tables'])
            <p class="text-sm text-gray-600 dark:text-gray-400 mb-2">Tables in this file:</p>
            <ul class="mb-4 list-disc list-inside text-sm text-gray-800 dark:text-gray-200">
                @foreach ($preview['tables'] as $table)
                    <li>{{ $table }}</li>
                @endforeach
            </ul>
        @endif

        <div class="flex items-center gap-3">
            @unless ($preview['conflicts'])
                <form action="{{ route('site.database.import', $siteId) }}" method="post">
                    @csrf
                    <input type="hidden" name="database_id" value="{{ $database->id }}">
                    <input type="hidden" name="token" value="{{ $preview['token'] }}">
                    <button
                        class="inline-flex items-center px-4 py-2.5 bg-purple-700 hover:bg-purple-800 text-white font-semibold rounded-lg">
                        Run import
                    </button>
                </form>
            @endunless
            <a href="{{ route('site.database', $siteId) }}"
                class="inline-flex items-center px-4 py-2.5 bg-gray-200 hover:bg-gray-300 dark:bg-gray-700 dark:hover:bg-gray-600 text-gray-800 dark:text-gray-100 font-semibold rounded-lg">
                Cancel
            </a>
        </div>
    </x-card>
@endsection
