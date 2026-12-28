<div>

    @if(!empty($catalogStats))
        <section class="mb-6 rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Catalog stats</h3>
            <div class="mt-3 flex flex-wrap gap-2 text-xs text-zinc-700 dark:text-zinc-300">
                <span class="rounded-full bg-zinc-100 px-2.5 py-1 dark:bg-zinc-800">Packages: {{ $catalogStats['total_packages'] }}</span>
                <span class="rounded-full bg-zinc-100 px-2.5 py-1 dark:bg-zinc-800">Active: {{ $catalogStats['active_packages'] }}</span>
                <span class="rounded-full bg-zinc-100 px-2.5 py-1 dark:bg-zinc-800">Downloads: {{ $catalogStats['total_downloads'] }}</span>
                <span class="rounded-full bg-zinc-100 px-2.5 py-1 dark:bg-zinc-800">Average rating: {{ $catalogStats['average_rating'] }}</span>
            </div>
            @if(!empty($catalogStats['by_category']))
                <div class="mt-3 flex flex-wrap gap-2">
                    @foreach($catalogStats['by_category'] as $category => $count)
                        <span class="rounded-full bg-zinc-100 px-2.5 py-1 text-xs text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ $category }} ({{ $count }})</span>
                    @endforeach
                </div>
            @endif
            @if(!empty($catalogStats['top_downloads']))
                <div class="mt-3 flex flex-wrap gap-2">
                    @foreach($catalogStats['top_downloads'] as $row)
                        <span class="rounded-full bg-zinc-100 px-2.5 py-1 text-xs text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ $row['package_name'] }} ({{ $row['downloads'] }})</span>
                    @endforeach
                </div>
            @endif
        </section>
    @endif

    @if(!empty($topDownloads))
        <section class="mb-6 rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Top downloads</h3>
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach($topDownloads as $row)
                    <span class="rounded-full bg-zinc-100 px-2.5 py-1 text-xs text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ $row['name'] }} ({{ $row['downloads'] }})</span>
                @endforeach
            </div>
        </section>
    @endif

    @if(!empty($authorCounts))
        <section class="mb-6 rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Packages per author</h3>
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach($authorCounts as $row)
                    <span class="rounded-full bg-zinc-100 px-2.5 py-1 text-xs text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ $row['author'] }} ({{ $row['packages'] }}){{ $row['rating_avg'] !== null ? ' · '.$row['rating_avg'].' avg rating ('.$row['ratings'].' '.($row['ratings'] === 1 ? 'rating' : 'ratings').')' : '' }}</span>
                @endforeach
            </div>
        </section>
    @endif

    @if(!empty($statusCounts))
        <section class="mb-6 rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Packages per status</h3>
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach($statusCounts as $row)
                    <span class="rounded-full bg-zinc-100 px-2.5 py-1 text-xs text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ $row['status'] }} ({{ $row['packages'] }})</span>
                @endforeach
            </div>
        </section>
    @endif

    @if(!empty($licenseCounts))
        <section class="mb-6 rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Packages per licence</h3>
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach($licenseCounts as $row)
                    <span class="rounded-full bg-zinc-100 px-2.5 py-1 text-xs text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ ucfirst($row['license']) }} ({{ $row['packages'] }}){{ $row['rating_avg'] !== null ? ' · '.$row['rating_avg'].' avg rating ('.$row['ratings'].' '.($row['ratings'] === 1 ? 'rating' : 'ratings').')' : '' }}</span>
                @endforeach
            </div>
        </section>
    @endif

    @if(!empty($categoryCounts))
        <section class="mb-6 rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Packages per category</h3>
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach($categoryCounts as $row)
                    <span class="rounded-full bg-zinc-100 px-2.5 py-1 text-xs text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ ucfirst($row['category']) }} ({{ $row['packages'] }}) · {{ $row['downloads'] }} downloads{{ $row['rating_avg'] !== null ? ' · '.$row['rating_avg'].' avg rating ('.$row['ratings'].' ratings)' : '' }}</span>
                @endforeach
            </div>
        </section>
    @endif

    <section class="mb-6 rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
        <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Add a package</h3>
        <div class="mt-3 grid gap-3 sm:grid-cols-2">
            <input type="text" wire:model="newPackage.package_name" placeholder="Package name (for example my-app)" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
            <input type="text" wire:model="newPackage.display_name" placeholder="Display name" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
            <input type="text" wire:model="newPackage.author" placeholder="Author" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
            <input type="text" wire:model="newPackage.version" placeholder="Version (for example 1.0.0)" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
            <input type="text" wire:model="newPackage.category" placeholder="Category (optional)" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
            <select wire:model="newPackage.license_type" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                @foreach($licenseTypes as $type)
                    <option value="{{ $type }}">{{ ucfirst($type) }}</option>
                @endforeach
            </select>
            <input type="url" wire:model="newPackage.repository_url" placeholder="Source URL (optional)" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
            <input type="url" wire:model="newPackage.documentation_url" placeholder="Documentation URL (optional)" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
            <input type="url" wire:model="newPackage.demo_url" placeholder="Demo URL (optional)" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950 sm:col-span-2">
            <textarea wire:model="newPackage.description" placeholder="Description" rows="2" class="rounded-lg border border-zinc-200 bg-white px-3 py-2 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950 sm:col-span-2"></textarea>
        </div>
        @error('newPackage.package_name') <p class="mt-2 text-xs text-red-600">{{ $message }}</p> @enderror
        @error('newPackage.display_name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
        @if(!empty($manifestErrors))
            <div class="mt-2 rounded-md bg-red-50 p-2 text-xs text-red-700 dark:bg-red-900/20 dark:text-red-300">
                <ul class="list-disc pl-4">
                    @foreach($manifestErrors as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        <button type="button" wire:click="createPackage" class="mt-3 rounded-lg bg-purple-700 px-3 py-2 text-sm font-medium text-white hover:bg-purple-800">Add package</button>
    </section>

    @if($editingId)
        <section class="mb-6 rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Edit package</h3>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <input type="text" wire:model="editPackage.display_name" placeholder="Display name" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                <input type="text" wire:model="editPackage.author" placeholder="Author" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                <input type="text" wire:model="editPackage.version" placeholder="Version" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                <input type="text" wire:model="editPackage.category" placeholder="Category (optional)" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                <select wire:model="editPackage.license_type" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                    @foreach($licenseTypes as $type)
                        <option value="{{ $type }}">{{ ucfirst($type) }}</option>
                    @endforeach
                </select>
                <input type="url" wire:model="editPackage.repository_url" placeholder="Source URL (optional)" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                <input type="url" wire:model="editPackage.documentation_url" placeholder="Documentation URL (optional)" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                <input type="url" wire:model="editPackage.demo_url" placeholder="Demo URL (optional)" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950 sm:col-span-2">
                <textarea wire:model="editPackage.description" placeholder="Description" rows="2" class="rounded-lg border border-zinc-200 bg-white px-3 py-2 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950 sm:col-span-2"></textarea>
            </div>
            @error('editPackage.repository_url') <p class="mt-2 text-xs text-red-600">{{ $message }}</p> @enderror
            @if(!empty($manifestErrors))
                <div class="mt-2 rounded-md bg-red-50 p-2 text-xs text-red-700 dark:bg-red-900/20 dark:text-red-300">
                    <ul class="list-disc pl-4">
                        @foreach($manifestErrors as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <div class="mt-4">
                <p class="text-sm font-medium text-zinc-700 dark:text-zinc-300">Screenshots</p>
                @php $editingPackage = $packages->firstWhere('id', $editingId); @endphp
                <ul class="mt-2 space-y-1">
                    @foreach($editingPackage?->screenshots ?? [] as $shot)
                        <li class="flex items-center gap-2 text-xs text-zinc-600 dark:text-zinc-400">
                            <span class="truncate">{{ $shot }}</span>
                            <button type="button" wire:click="removeScreenshot('{{ $shot }}')" class="text-red-600 hover:underline">Remove</button>
                        </li>
                    @endforeach
                </ul>
                <div class="mt-2 flex gap-2">
                    <input type="url" wire:model="screenshotDraft" placeholder="Screenshot URL" class="h-9 w-72 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                    <button type="button" wire:click="addScreenshot" class="rounded-lg border border-purple-300 px-3 py-2 text-sm font-medium text-purple-800 hover:bg-purple-100 dark:text-purple-200">Add screenshot</button>
                </div>
                @error('screenshotDraft') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <div class="mt-3 flex gap-2">
                <button type="button" wire:click="saveEdit" class="rounded-lg bg-purple-700 px-3 py-2 text-sm font-medium text-white hover:bg-purple-800">Save changes</button>
                <button type="button" wire:click="cancelEdit" class="rounded-lg border border-zinc-300 px-3 py-2 text-sm font-medium text-zinc-700 hover:bg-zinc-50 dark:text-zinc-300">Cancel</button>
            </div>
        </section>
    @endif

    <section class="mb-6 rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
        <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Search synonyms</h3>
        <div class="mt-3 flex flex-wrap items-center gap-2">
            <input type="text" wire:model="synonymTerm" placeholder="Search term" class="h-9 w-44 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
            <input type="text" wire:model="synonymValue" placeholder="Synonym" class="h-9 w-44 rounded-lg border border-zinc-200 bg-white px-3 text-sm outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
            <button type="button" wire:click="addSynonym" class="rounded-lg bg-purple-700 px-3 py-2 text-sm font-medium text-white hover:bg-purple-800">Add synonym</button>
        </div>
        <ul class="mt-3 space-y-1">
            @foreach($synonyms as $synonym)
                <li class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                    <span>{{ $synonym->term }} → {{ $synonym->synonym }}</span>
                    <button type="button" wire:click="deleteSynonym('{{ $synonym->id }}')" class="text-xs text-red-600 hover:underline">Remove</button>
                </li>
            @endforeach
        </ul>
    </section>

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
                        <th class="p-4 font-medium text-zinc-500 dark:text-zinc-400">Category</th>
                        <th class="p-4 font-medium text-zinc-500 dark:text-zinc-400">Tags</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($packages as $package)
                        <tr class="border-b border-zinc-100 dark:border-zinc-800">
                            <td class="p-4">
                                <p class="font-semibold text-zinc-900 dark:text-white">{{ $package->display_name }}</p>
                                <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $package->package_name }}</p>
                                <button type="button" wire:click="startEdit('{{ $package->id }}')" class="mt-1 text-xs font-medium text-purple-700 hover:underline dark:text-purple-300">Edit</button>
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
                            <td class="p-4">
                                <p class="text-sm text-zinc-700 dark:text-zinc-300">{{ $package->category ?? 'None' }}</p>
                                <div class="mt-2 flex gap-1">
                                    <input type="text" wire:model="categoryDrafts.{{ $package->id }}" placeholder="Category" class="h-8 w-24 rounded-lg border border-zinc-200 bg-white px-2 text-xs outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                                    <button type="button" wire:click="setCategory('{{ $package->id }}')" class="rounded-lg bg-purple-700 px-2 py-1 text-xs font-medium text-white hover:bg-purple-800">Save</button>
                                </div>
                            </td>
                            <td class="p-4">
                                <div class="flex flex-wrap gap-1">
                                    @foreach($package->tags ?? [] as $tag)
                                        <span class="inline-flex items-center gap-1 rounded-full bg-zinc-100 px-2 py-0.5 text-xs text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">
                                            {{ $tag }}
                                            <button type="button" wire:click="removeTag('{{ $package->id }}', '{{ $tag }}')" class="hover:text-red-600" aria-label="Remove tag {{ $tag }}">×</button>
                                        </span>
                                    @endforeach
                                </div>
                                <div class="mt-2 flex gap-1">
                                    <input type="text" wire:model="tagDrafts.{{ $package->id }}" placeholder="New tag" class="h-8 w-24 rounded-lg border border-zinc-200 bg-white px-2 text-xs outline-none focus:border-purple-700 dark:border-zinc-800 dark:bg-zinc-950">
                                    <button type="button" wire:click="addTag('{{ $package->id }}')" class="rounded-lg bg-purple-700 px-2 py-1 text-xs font-medium text-white hover:bg-purple-800">Add</button>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
