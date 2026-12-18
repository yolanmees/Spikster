<div>
    <h3>Restrict panel to one domain</h3>
    <p>Warning: direct IP access will stop working after you enable this.</p>
    @if($message) <p>{{ $message }}</p> @endif
    @if($error) <p>{{ $error }}</p> @endif
    <input type="text" wire:model="domain" placeholder="example.com" />
    <button wire:click="enable">Enable</button>
    <button wire:click="disable">Disable</button>
</div>
