<div>
    <h2 class="text-lg font-semibold mb-4">Config Preflight</h2>

    <div class="mb-4 flex items-center gap-2">
        <select wire:model="format" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm">
            <option value="json">JSON</option>
            <option value="csv">CSV</option>
        </select>
        <button type="button" wire:click="export" class="px-3 py-1 rounded bg-blue-600 text-white">
            Download
        </button>
    </div>

    <p class="mb-2">Missing items: {{ $missing }}</p>

    <h3 class="font-medium mt-4 mb-1">Environment keys</h3>
    <ul class="mb-4">
        @foreach ($env as $item)
            <li>{{ $item['name'] }}: {{ $item['status'] }}</li>
        @endforeach
    </ul>

    <h3 class="font-medium mb-1">PHP extensions</h3>
    <ul class="mb-4">
        @foreach ($extensions as $item)
            <li>{{ $item['name'] }}: {{ $item['status'] }}</li>
        @endforeach
    </ul>

    <h3 class="font-medium mb-1">Directories</h3>
    <ul>
        @foreach ($directories as $item)
            <li>{{ $item['name'] }}: {{ $item['status'] }}</li>
        @endforeach
    </ul>
</div>
