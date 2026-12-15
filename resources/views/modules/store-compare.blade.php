@extends('layouts.app')

@section('title', 'Compare apps')

@section('content')
    <div class="mb-8">
        <p class="text-sm text-gray-500 dark:text-gray-400">
            <a href="{{ route('modules.store') }}" class="hover:underline">App Store</a> · Compare
        </p>
        <h2 class="mt-2 text-3xl font-bold text-gray-900 dark:text-white">Compare apps</h2>
    </div>

    @if($packages->isEmpty())
        <p class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700">
            Pick apps on a detail page to compare them here.
        </p>
    @else
        <div class="overflow-x-auto rounded-lg border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-zinc-200 dark:border-zinc-800">
                        <th class="p-4 font-medium text-zinc-500 dark:text-zinc-400">Feature</th>
                        @foreach($packages as $item)
                            <th class="p-4 font-semibold text-zinc-900 dark:text-white">
                                <a href="{{ route('modules.store.show', $item->slug ?? $item->package_name) }}" class="hover:underline">{{ $item->display_name }}</a>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="text-zinc-600 dark:text-zinc-400">
                    @foreach([
                        ['Version', fn ($item) => $item->version],
                        ['Licence', fn ($item) => ucfirst($item->license_type)],
                        ['Author', fn ($item) => $item->author],
                        ['Downloads', fn ($item) => $item->downloads],
                        ['Rating', fn ($item) => $item->rating_count > 0 ? $item->rating.' ('.$item->rating_count.')' : 'No reviews yet'],
                        ['Minimum panel version', fn ($item) => $item->minimum_core_version ?? 'Any'],
                        ['Last update', fn ($item) => $item->last_updated?->toFormattedDateString() ?? 'Unknown'],
                        ['Tags', fn ($item) => !empty($item->tags) ? implode(', ', $item->tags) : 'None'],
                        ['Verified developer', fn ($item) => $item->is_verified ? 'Yes' : 'No'],
                    ] as [$label, $value])
                        <tr class="border-b border-zinc-100 dark:border-zinc-800">
                            <th class="p-4 font-medium text-zinc-500 dark:text-zinc-400">{{ $label }}</th>
                            @foreach($packages as $item)
                                <td class="p-4">{{ $value($item) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
