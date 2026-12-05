@extends('layouts.app')

@section('title', 'Restore all sites')

@section('content')
    <div class="space-y-6">
        <x-page-header title="Restore all sites" subtitle="Queued restore of the newest backup per site">
            <x-slot name="actions">
                <x-back-button :href="route('dashboard')" label="Back to Dashboard" />
            </x-slot>
        </x-page-header>

        @livewire('backup.restore-all-sites')
    </div>
@endsection
