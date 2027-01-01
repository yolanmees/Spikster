<div>
    <h2 class="text-lg font-semibold mb-4">Module Verification</h2>

    <ul>
        @foreach ($modules as $module)
            <li>{{ $module['package'] }}: signature {{ $module['signature'] }}, checksum {{ $module['checksum'] }}, status {{ $module['status'] }}</li>
        @endforeach
    </ul>
</div>
