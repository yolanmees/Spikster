@extends('layouts.app')

@section('title', 'App Store Admin')

@section('content')
    <div class="mb-8">
        <p class="text-sm text-gray-500 dark:text-gray-400">
            <a href="{{ route('modules.store') }}" class="hover:underline">App Store</a> · Admin
        </p>
        <h2 class="mt-2 text-3xl font-bold text-gray-900 dark:text-white">App Store Admin</h2>
        <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">
            Set apps active or inactive, mark featured apps and verified developers.
        </p>
    </div>

    @livewire('module-store-admin')
@endsection
