<div>
    <h2 class="text-lg font-semibold mb-4">Module Checksums</h2>

    <ul>
        @foreach ($modules as $module)
            <li>{{ $module['package'] }}: {{ $module['algorithm'] }} {{ $module['checksum'] }}</li>
        @endforeach
    </ul>
</div>
