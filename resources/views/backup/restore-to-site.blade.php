@extends('layouts.app')

@section('title', 'Restore to another site')

@section('content')
    <div class="space-y-6">
        <x-page-header title="Restore to another site" subtitle="Copy a finished backup onto another site on the same server">
            <x-slot name="actions">
                <x-back-button :href="route('backups.index', $site->site_id)" label="Back to Backups" />
            </x-slot>
        </x-page-header>

        @livewire('backup.restore-to-site', ['site' => $site])
    </div>
@endsection
