<div>
    @if($message)
        <div>{{ $message }}</div>
    @endif
    <ul>
        @foreach($versions as $version)
            <li>
                PHP {{ $version }}
                @if(in_array($version, $installed))
                    installed
                    <button wire:click="remove('{{ $version }}')" wire:loading.attr="disabled">Remove</button>
                @else
                    not installed
                    <button wire:click="install('{{ $version }}')" wire:loading.attr="disabled">Install</button>
                @endif
            </li>
        @endforeach
    </ul>
</div>
