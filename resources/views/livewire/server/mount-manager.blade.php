<div class="space-y-3">
    <div class="flex items-center justify-between">
        <p class="text-xs text-zinc-500 dark:text-zinc-400">Mount entries in fstab</p>
        <button wire:click="refresh" type="button"
            class="inline-flex items-center rounded-lg border border-zinc-200 bg-white px-2.5 py-1 text-xs font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200">
            Refresh
        </button>
    </div>

    @if ($error)
        <p class="text-xs text-red-600 dark:text-red-400">{{ $error }}</p>
    @endif

    @if ($message)
        <p class="text-xs text-green-600 dark:text-green-400">{{ $message }}</p>
    @endif

    @if (count($mounts) === 0)
        <p class="text-xs text-zinc-500 dark:text-zinc-400">No mount entries found.</p>
    @else
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="text-zinc-500 dark:text-zinc-400">
                    <tr>
                        <th class="py-1.5 pr-3 font-medium">Device</th>
                        <th class="py-1.5 pr-3 font-medium">Mount point</th>
                        <th class="py-1.5 pr-3 font-medium">File system</th>
                        <th class="py-1.5 pr-3 font-medium">Options</th>
                        <th class="py-1.5 font-medium">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($mounts as $mount)
                        <tr>
                            <td class="py-2 pr-3 font-medium text-zinc-950 dark:text-white">{{ $mount['device'] ?? '' }}</td>
                            <td class="py-2 pr-3 text-zinc-600 dark:text-zinc-300">{{ $mount['mount_point'] ?? '' }}</td>
                            <td class="py-2 pr-3 text-zinc-600 dark:text-zinc-300">{{ $mount['fs_type'] ?? '' }}</td>
                            <td class="py-2 pr-3 text-zinc-600 dark:text-zinc-300">{{ $mount['options'] ?? '' }}</td>
                            <td class="py-2">
                                <div class="flex gap-2">
                                    <button wire:click="startEdit(@js($mount['mount_point'] ?? ''))" type="button"
                                        class="rounded-lg border border-zinc-200 px-2 py-1 text-xs font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-200">
                                        Edit
                                    </button>
                                    <button wire:click="applyMount(@js($mount['mount_point'] ?? ''))" type="button"
                                        class="rounded-lg border border-zinc-200 px-2 py-1 text-xs font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-200">
                                        Apply now
                                    </button>
                                    <button wire:click="removeMount(@js($mount['mount_point'] ?? ''))" wire:confirm="Remove this mount entry?" type="button"
                                        class="rounded-lg border border-red-200 px-2 py-1 text-xs font-medium text-red-600 hover:bg-red-50 dark:border-red-900 dark:text-red-400">
                                        Remove
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($editingMountPoint)
        <div class="rounded-lg border border-zinc-200 p-2 dark:border-zinc-700">
            <p class="mb-2 text-xs font-medium text-zinc-600 dark:text-zinc-300">Editing {{ $editingMountPoint }}</p>
            <div class="grid gap-2 sm:grid-cols-2">
                <div>
                    <label for="edit_mount_device" class="block text-xs font-medium text-zinc-600 dark:text-zinc-300">Device</label>
                    <input type="text" wire:model="device" id="edit_mount_device"
                        class="mt-1 w-full rounded-lg border border-zinc-200 bg-white px-2 py-1 text-xs dark:border-zinc-700 dark:bg-zinc-900">
                </div>
                <div>
                    <label for="edit_mount_fs_type" class="block text-xs font-medium text-zinc-600 dark:text-zinc-300">File system</label>
                    <select wire:model="fsType" id="edit_mount_fs_type"
                        class="mt-1 w-full rounded-lg border border-zinc-200 bg-white px-2 py-1 text-xs dark:border-zinc-700 dark:bg-zinc-900">
                        @foreach (['ext4', 'ext3', 'ext2', 'xfs', 'btrfs', 'vfat', 'tmpfs', 'nfs', 'nfs4'] as $type)
                            <option value="{{ $type }}">{{ $type }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label for="edit_mount_options" class="block text-xs font-medium text-zinc-600 dark:text-zinc-300">Options</label>
                    <input type="text" wire:model="options" id="edit_mount_options"
                        class="mt-1 w-full rounded-lg border border-zinc-200 bg-white px-2 py-1 text-xs dark:border-zinc-700 dark:bg-zinc-900">
                </div>
            </div>
            <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">The mount point stays the same. A backup of fstab is saved.</p>
            <div class="mt-2 flex gap-2">
                <button wire:click="updateMount" type="button"
                    class="inline-flex items-center rounded-lg bg-zinc-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-zinc-700 dark:bg-white dark:text-zinc-900">
                    Save entry
                </button>
                <button wire:click="cancelEdit" type="button"
                    class="inline-flex items-center rounded-lg border border-zinc-200 px-3 py-1.5 text-xs font-medium text-zinc-700 dark:border-zinc-700 dark:text-zinc-200">
                    Cancel
                </button>
            </div>
        </div>
    @else
    <div class="grid gap-2 border-t border-zinc-100 pt-3 dark:border-zinc-800 sm:grid-cols-2">
        <div>
            <label for="mount_device" class="block text-xs font-medium text-zinc-600 dark:text-zinc-300">Device</label>
            <input type="text" wire:model="device" id="mount_device" placeholder="/dev/sdb1"
                class="mt-1 w-full rounded-lg border border-zinc-200 bg-white px-2 py-1 text-xs dark:border-zinc-700 dark:bg-zinc-900">
        </div>
        <div>
            <label for="mount_point" class="block text-xs font-medium text-zinc-600 dark:text-zinc-300">Mount point</label>
            <input type="text" wire:model="mountPoint" id="mount_point" placeholder="/mnt/backup"
                class="mt-1 w-full rounded-lg border border-zinc-200 bg-white px-2 py-1 text-xs dark:border-zinc-700 dark:bg-zinc-900">
        </div>
        <div>
            <label for="mount_fs_type" class="block text-xs font-medium text-zinc-600 dark:text-zinc-300">File system</label>
            <select wire:model="fsType" id="mount_fs_type"
                class="mt-1 w-full rounded-lg border border-zinc-200 bg-white px-2 py-1 text-xs dark:border-zinc-700 dark:bg-zinc-900">
                @foreach (['ext4', 'ext3', 'ext2', 'xfs', 'btrfs', 'vfat', 'tmpfs', 'nfs', 'nfs4'] as $type)
                    <option value="{{ $type }}">{{ $type }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="mount_options" class="block text-xs font-medium text-zinc-600 dark:text-zinc-300">Options</label>
            <input type="text" wire:model="options" id="mount_options" placeholder="defaults"
                class="mt-1 w-full rounded-lg border border-zinc-200 bg-white px-2 py-1 text-xs dark:border-zinc-700 dark:bg-zinc-900">
        </div>
    </div>

    <button wire:click="addMount" type="button"
        class="inline-flex items-center rounded-lg bg-zinc-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-zinc-700 dark:bg-white dark:text-zinc-900">
        Add mount entry
    </button>
    <p class="text-xs text-zinc-500 dark:text-zinc-400">The entry is checked and written to fstab with a backup. It is used on the next boot.</p>

    @endif

    <div class="border-t border-zinc-100 pt-3 dark:border-zinc-800">
        <p class="mb-2 text-xs font-medium text-zinc-600 dark:text-zinc-300">Create a partition</p>
        <div class="grid gap-2 sm:grid-cols-3">
            <div>
                <label for="partition_device" class="block text-xs font-medium text-zinc-600 dark:text-zinc-300">Whole disk</label>
                <input type="text" wire:model="partitionDevice" id="partition_device" placeholder="/dev/sdb"
                    class="mt-1 w-full rounded-lg border border-zinc-200 bg-white px-2 py-1 text-xs dark:border-zinc-700 dark:bg-zinc-900">
            </div>
            <div>
                <label for="partition_start" class="block text-xs font-medium text-zinc-600 dark:text-zinc-300">Start</label>
                <input type="text" wire:model="partitionStart" id="partition_start" placeholder="1M"
                    class="mt-1 w-full rounded-lg border border-zinc-200 bg-white px-2 py-1 text-xs dark:border-zinc-700 dark:bg-zinc-900">
            </div>
            <div>
                <label for="partition_size" class="block text-xs font-medium text-zinc-600 dark:text-zinc-300">Size</label>
                <input type="text" wire:model="partitionSize" id="partition_size" placeholder="10G"
                    class="mt-1 w-full rounded-lg border border-zinc-200 bg-white px-2 py-1 text-xs dark:border-zinc-700 dark:bg-zinc-900">
            </div>
        </div>
        <label class="mt-2 flex items-center gap-2 text-xs text-zinc-600 dark:text-zinc-300">
            <input type="checkbox" wire:model="partitionConfirm" class="rounded border-zinc-300">
            I checked the disk and want to change its partition table
        </label>
        <button wire:click="createPartition" wire:confirm="Create a new partition on this disk?" type="button"
            class="mt-2 inline-flex items-center rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-xs font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200">
            Create partition
        </button>
        <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">A mounted disk is refused. Format the new partition before adding a mount entry.</p>
    </div>

    @if ($backupAvailable)
        <button wire:click="restoreBackup" wire:confirm="Restore the saved fstab?" type="button"
            class="inline-flex items-center rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-xs font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200">
            Restore fstab backup
        </button>
    @endif
</div>
