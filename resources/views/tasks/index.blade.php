@extends('layouts.app')

@section('title', 'Tasks')

@section('topbar-title', 'Tasks')

@section('content')
    <div class="space-y-6">
        <x-page-header title="Tasks" subtitle="Watch long jobs and cancel pending work">
        </x-page-header>

        @livewire('tasks.long-task-list')
    </div>
@endsection
