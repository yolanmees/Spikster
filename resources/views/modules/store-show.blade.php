@extends('layouts.app')

@section('title', $package->display_name)

@section('content')
    <div class="mb-8">
        <p class="text-sm text-gray-500 dark:text-gray-400">
            <a href="{{ route('modules.store') }}" class="hover:underline">App Store</a> · {{ $package->package_name }}
        </p>
        <div class="mt-2 flex flex-wrap items-center gap-3">
            <h2 class="text-3xl font-bold text-gray-900 dark:text-white">{{ $package->display_name }}</h2>
            @if($installed)
                <span class="rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-700 dark:bg-green-700/20 dark:text-green-300">Installed</span>
            @endif
            @if($package->is_verified)
                <span class="rounded-full bg-purple-100 px-2 py-0.5 text-xs font-medium text-purple-700 dark:bg-purple-700/20 dark:text-purple-300">Verified developer</span>
            @endif
        </div>
        <p class="mt-2 max-w-3xl text-sm text-gray-600 dark:text-gray-400">{{ $package->description }}</p>
    </div>

    @if(!empty($package->screenshots))
        <div class="mb-8 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach($package->screenshots as $shot)
                <img src="{{ $shot }}" alt="Screenshot of {{ $package->display_name }}" class="rounded-lg border border-zinc-200 dark:border-zinc-800">
            @endforeach
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="rounded-lg border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Version and licence</h3>
            <dl class="mt-3 space-y-2 text-sm text-zinc-600 dark:text-zinc-400">
                <div class="flex justify-between"><dt>Version</dt><dd class="font-medium text-zinc-900 dark:text-white">{{ $package->version }}</dd></div>
                <div class="flex justify-between"><dt>Licence</dt><dd class="font-medium text-zinc-900 dark:text-white">{{ ucfirst($package->license_type) }}</dd></div>
                <div class="flex justify-between"><dt>Category</dt><dd class="font-medium text-zinc-900 dark:text-white">{{ $package->category ? ucfirst($package->category) : 'None' }}</dd></div>
                <div class="flex justify-between"><dt>Author</dt><dd class="font-medium text-zinc-900 dark:text-white">{{ $package->author }}</dd></div>
                <div class="flex justify-between"><dt>Downloads</dt><dd class="font-medium text-zinc-900 dark:text-white">{{ $package->downloads }}</dd></div>
                @if($package->rating_count > 0)
                    <div class="flex justify-between"><dt>Rating</dt><dd class="font-medium text-zinc-900 dark:text-white">{{ $package->rating }} ({{ $package->rating_count }})</dd></div>
                @endif
                @if($package->last_updated)
                    <div class="flex justify-between"><dt>Last update</dt><dd class="font-medium text-zinc-900 dark:text-white">{{ $package->last_updated->toFormattedDateString() }}</dd></div>
                @endif
            </dl>
            <div class="mt-4 flex flex-wrap gap-3 text-sm">
                @if($package->repository_url)
                    <a href="{{ $package->repository_url }}" target="_blank" rel="noopener" class="font-medium text-purple-700 hover:underline dark:text-purple-300">Source code</a>
                @endif
                @if($package->documentation_url)
                    <a href="{{ $package->documentation_url }}" target="_blank" rel="noopener" class="font-medium text-purple-700 hover:underline dark:text-purple-300">Documentation</a>
                @endif
                @if($package->demo_url)
                    <a href="{{ $package->demo_url }}" target="_blank" rel="noopener" class="font-medium text-purple-700 hover:underline dark:text-purple-300">Live demo</a>
                @endif
            </div>
        </section>

        <section class="rounded-lg border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Compatibility</h3>
            <dl class="mt-3 space-y-2 text-sm text-zinc-600 dark:text-zinc-400">
                <div class="flex justify-between"><dt>Minimum panel version</dt><dd class="font-medium text-zinc-900 dark:text-white">{{ $package->minimum_core_version ?? 'Any' }}</dd></div>
                @if($package->compatibility)
                    @foreach($package->compatibility as $key => $value)
                        <div class="flex justify-between"><dt>{{ ucfirst(str_replace('_', ' ', (string) $key)) }}</dt><dd class="font-medium text-zinc-900 dark:text-white">{{ is_array($value) ? implode(', ', $value) : $value }}</dd></div>
                    @endforeach
                @endif
            </dl>
            @if(!empty($package->tags))
                <div class="mt-4 flex flex-wrap gap-2">
                    @foreach($package->tags as $tag)
                        <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-xs text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ $tag }}</span>
                    @endforeach
                </div>
            @endif
        </section>

        <section class="rounded-lg border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Related apps</h3>
            @if($related->isEmpty())
                <p class="mt-3 text-sm text-zinc-500 dark:text-zinc-400">No related apps yet.</p>
            @else
                <form method="GET" action="{{ route('modules.store.compare') }}" class="mt-3 space-y-3">
                    <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                        <input type="checkbox" name="packages[]" value="{{ $package->slug ?? $package->package_name }}" checked>
                        {{ $package->display_name }} (this app)
                    </label>
                    @foreach($related as $item)
                        <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                            <input type="checkbox" name="packages[]" value="{{ $item->slug ?? $item->package_name }}">
                            {{ $item->display_name }}
                        </label>
                    @endforeach
                    <button type="submit" class="rounded-lg bg-purple-700 px-3 py-2 text-sm font-medium text-white hover:bg-purple-800">Compare selected</button>
                </form>
                <ul class="mt-3 space-y-3">
                    @foreach($related as $item)
                        <li>
                            <a href="{{ route('modules.store.show', $item->slug ?? $item->package_name) }}" class="text-sm font-medium text-purple-700 hover:underline dark:text-purple-300">{{ $item->display_name }}</a>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $item->package_name }} · {{ $item->downloads }} downloads</p>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
@endsection
