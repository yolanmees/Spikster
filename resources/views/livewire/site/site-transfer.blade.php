<div class="space-y-3">
    <div>
        <p class="text-sm font-medium text-zinc-900 dark:text-white">Customer</p>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">Move this site to another customer. The old owner loses full access. Other access stays in place.</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <select wire:model="userId" aria-label="Customer"
            class="flex-1 min-w-40 px-4 py-2.5 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 text-zinc-950 dark:text-white text-sm focus:ring-2 focus:ring-purple-700 focus:border-transparent transition-all">
            <option value="">Pick a customer</option>
            @foreach ($customers as $customer)
                <option value="{{ $customer->id }}">{{ $customer->name }} ({{ $customer->email }})</option>
            @endforeach
        </select>
        <button type="button" wire:click="transfer" wire:loading.attr="disabled"
            class="px-4 py-2.5 bg-zinc-950 hover:bg-zinc-800 dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-100 text-white font-semibold rounded-lg text-sm transition-colors">
            Move site
        </button>
    </div>
    @if ($message)
        <p class="text-xs {{ $error ? 'text-red-600' : 'text-green-600' }}">{{ $message }}</p>
    @endif
</div>
