@extends('layouts.app')

@section('title', 'Restore to another server')

@section('content')
    <div class="space-y-6">
        <x-page-header title="Restore to another server" subtitle="Copy a finished backup onto a site on another managed server">
            <x-slot name="actions">
                <x-back-button :href="route('backups.index', $site->site_id)" label="Back to Backups" />
            </x-slot>
        </x-page-header>

        @livewire('backup.restore-to-other-server', ['site' => $site])
    </div>
@endsection
