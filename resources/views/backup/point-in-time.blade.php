@extends('layouts.app')

@section('title', 'Point in time database restore')

@section('content')
    <div class="space-y-6">
        <x-page-header title="Point in time database restore" subtitle="{{ $site->domain }}">
            <x-slot name="actions">
                <x-back-button :href="route('backups.index', $site->site_id)" label="Back to Backups" />
            </x-slot>
        </x-page-header>

        @livewire('backup.point-in-time-restore', ['site' => $site])
    </div>
@endsection
