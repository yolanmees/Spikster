@extends('layouts.guest')

@section('title', 'Accept invitation')

@section('content')
<div class="mx-auto max-w-md rounded-lg border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
    <h1 class="text-lg font-semibold text-zinc-900 dark:text-white">Set up your account</h1>
    <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Choose a name and password for {{ $email }}.</p>

    @if (session('error'))
        <p class="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-900/20 dark:text-red-300">{{ session('error') }}</p>
    @endif

    <form method="POST" action="{{ route('invite.accept', $token) }}" class="mt-5 space-y-4">
        @csrf
        <div>
            <label class="block text-sm font-medium text-zinc-700 dark:text-zinc-300" for="name">Name</label>
            <input id="name" name="name" type="text" required value="{{ old('name') }}" class="mt-1 w-full rounded-lg border border-zinc-200 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
            @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="block text-sm font-medium text-zinc-700 dark:text-zinc-300" for="password">Password</label>
            <input id="password" name="password" type="password" required minlength="8" class="mt-1 w-full rounded-lg border border-zinc-200 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
            @error('password') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="block text-sm font-medium text-zinc-700 dark:text-zinc-300" for="password_confirmation">Confirm password</label>
            <input id="password_confirmation" name="password_confirmation" type="password" required minlength="8" class="mt-1 w-full rounded-lg border border-zinc-200 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
        </div>
        <button type="submit" class="rounded-lg bg-purple-700 px-4 py-2 text-sm font-medium text-white hover:bg-purple-800">Set password</button>
    </form>
</div>
@endsection
