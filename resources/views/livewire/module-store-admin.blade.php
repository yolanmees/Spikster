<div>
    @if($packages->isEmpty())
        <p class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700">
            No packages in the catalog yet.
        </p>
    @else
        <div class="overflow-x-auto rounded-lg border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-zinc-200 dark:border-zinc-800">
                        <th class="p-4 font-medium text-zinc-500 dark:text-zinc-400">App</th>
                        <th class="p-4 font-medium text-zinc-500 dark:text-zinc-400">Active</th>
                        <th class="p-4 font-medium text-zinc-500 dark:text-zinc-400">Featured</th>
                        <th class="p-4 font-medium text-zinc-500 dark:text-zinc-400">Verified</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($packages as $package)
                        <tr class="border-b border-zinc-100 dark:border-zinc-800">
                            <td class="p-4">
                                <p class="font-semibold text-zinc-900 dark:text-white">{{ $package->display_name }}</p>
                                <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $package->package_name }}</p>
                            </td>
                            <td class="p-4">
                                <button type="button" wire:click="toggleActive('{{ $package->id }}')" class="rounded-full px-2.5 py-1 text-xs font-medium {{ $package->is_active ? 'bg-green-100 text-green-700' : 'bg-zinc-100 text-zinc-600' }}">
                                    {{ $package->is_active ? 'Active' : 'Inactive' }}
                                </button>
                            </td>
                            <td class="p-4">
                                <button type="button" wire:click="toggleFeatured('{{ $package->id }}')" class="rounded-full px-2.5 py-1 text-xs font-medium {{ $package->is_featured ? 'bg-purple-100 text-purple-700' : 'bg-zinc-100 text-zinc-600' }}">
                                    {{ $package->is_featured ? 'Featured' : 'Not featured' }}
                                </button>
                            </td>
                            <td class="p-4">
                                <button type="button" wire:click="toggleVerified('{{ $package->id }}')" class="rounded-full px-2.5 py-1 text-xs font-medium {{ $package->is_verified ? 'bg-purple-100 text-purple-700' : 'bg-zinc-100 text-zinc-600' }}">
                                    {{ $package->is_verified ? 'Verified' : 'Not verified' }}
                                </button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
