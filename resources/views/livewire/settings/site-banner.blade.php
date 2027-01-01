<div>
    <form wire:submit="save">
        <textarea wire:model="text" rows="2" class="w-full rounded-lg border border-zinc-200 dark:border-zinc-800 p-2"></textarea>
        <label class="inline-flex items-center gap-2">
            <input type="checkbox" wire:model="active">
            Active
        </label>
        <button type="submit" class="btn">Save banner</button>
    </form>
</div>