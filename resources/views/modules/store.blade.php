@extends('layouts.app')

@section('title', 'App Store')

@section('content')
    <div class="mb-8">
        <h2 class="text-3xl font-bold text-gray-900 dark:text-white">App Store</h2>
        <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">
            Browse Spikster packages and modules. Paid packages show their price and licence. Payments come at a later stage.
        </p>
    </div>

    @livewire('module-store')
@endsection
