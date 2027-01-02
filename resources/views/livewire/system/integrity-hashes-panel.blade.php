<div>
    <h2 class="text-lg font-semibold mb-4">Module Integrity Hashes</h2>

    <div class="mb-4 flex items-center gap-2">
        <select wire:model="format" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm">
            <option value="json">JSON</option>
            <option value="csv">CSV</option>
        </select>
        <button type="button" wire:click="export" class="px-3 py-1 rounded bg-blue-600 text-white">
            Download
        </button>
    </div>

    @foreach ($modules as $module)
        <h3 class="font-medium mt-4 mb-1">{{ $module['module'] }}</h3>
        <ul class="mb-4">
            @foreach ($module['files'] as $file)
                <li>{{ $file['file'] }}: {{ $file['sha256'] }}</li>
            @endforeach
        </ul>
    @endforeach
</div>
