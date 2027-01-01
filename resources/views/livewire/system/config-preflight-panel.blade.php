<div>
    <h2 class="text-lg font-semibold mb-4">Config Preflight</h2>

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
