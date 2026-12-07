<section class="overflow-hidden rounded-lg border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900"
    wire:poll.5s>
    <div class="flex items-center justify-between border-b border-zinc-200 p-5 dark:border-zinc-800">
        <div>
            <h2 class="text-base font-semibold">Long tasks</h2>
            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Status of queued work you started.</p>
        </div>
    </div>

    @if($tasks->isEmpty())
        <div class="py-12 text-center text-sm text-zinc-500 dark:text-zinc-400">
            No long tasks yet.
        </div>
    @else
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-800">
                <thead class="bg-zinc-50 text-left text-xs font-medium uppercase text-zinc-500 dark:bg-zinc-950 dark:text-zinc-400">
                    <tr>
                        <th class="px-5 py-3">Task</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3">Progress</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                    @foreach($tasks as $task)
                        <tr>
                            <td class="px-5 py-4">
                                <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $task->label }}</span>
                                @if($task->error_message)
                                    <span class="block text-xs text-red-600 dark:text-red-400">{{ $task->error_message }}</span>
                                @endif
                            </td>
                            <td class="px-5 py-4">
                                <span class="rounded-full bg-zinc-100 px-2 py-1 text-xs font-medium text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200">
                                    {{ ucfirst($task->status) }}
                                </span>
                            </td>
                            <td class="px-5 py-4 text-zinc-500 dark:text-zinc-400">
                                {{ $task->done }}/{{ $task->total }}
                            </td>
                            <td class="px-5 py-4 text-right">
                                @if(in_array($task->status, ['queued', 'running'], true))
                                    <button type="button" wire:click="cancel({{ $task->id }})"
                                        wire:loading.attr="disabled" wire:target="cancel({{ $task->id }})"
                                        class="rounded-lg border border-zinc-200 px-2.5 py-1.5 text-xs font-medium hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800">
                                        Cancel
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
