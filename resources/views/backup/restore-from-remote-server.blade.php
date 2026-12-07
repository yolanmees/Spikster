@extends('layouts.app')

@section('title', 'Restore from another server')

@section('content')
    <div class="space-y-6">
        <x-page-header title="Restore from another server" subtitle="Copy a finished backup from another managed server onto a site on a third server">
            <x-slot name="actions">
                <x-back-button :href="route('backups.index', $site->site_id)" label="Back to Backups" />
            </x-slot>
        </x-page-header>

        @livewire('backup.restore-from-remote-server', ['site' => $site])
    </div>
@endsection
