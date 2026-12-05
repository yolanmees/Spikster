@extends('layouts.app')

@section('title', 'App Catalog')

@section('content')
    <div class="space-y-6">
        <x-page-header title="App Catalog" subtitle="Install a known app on a fresh site">
        </x-page-header>

        @livewire('app-catalog')
    </div>
@endsection
