<div>
    <h2 class="text-lg font-semibold mb-4">Module Integrity Hashes</h2>

    @foreach ($modules as $module)
        <h3 class="font-medium mt-4 mb-1">{{ $module['module'] }}</h3>
        <ul class="mb-4">
            @foreach ($module['files'] as $file)
                <li>{{ $file['file'] }}: {{ $file['sha256'] }}</li>
            @endforeach
        </ul>
    @endforeach
</div>
