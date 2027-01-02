<div>
    <h2 class="text-lg font-semibold mb-4">Config Preflight</h2>

    <button type="button" wire:click="export" class="mb-4 px-3 py-1 rounded bg-blue-600 text-white">
        Download JSON
    </button>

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
