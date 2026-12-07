<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Server;
use App\Services\DaemonService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DiskMountController extends Controller
{
    private const FS_TYPES = ['ext2', 'ext3', 'ext4', 'xfs', 'btrfs', 'vfat', 'tmpfs', 'nfs', 'nfs4'];

    private const MOUNT_OPTIONS = [
        'defaults', 'rw', 'ro', 'noauto', 'nosuid', 'nodev', 'noexec',
        'atime', 'noatime', 'relatime', '_netdev',
    ];

    public function __construct(protected DaemonService $daemon) {}

    /**
     * Change one saved mount entry.
     *
     * @OA\Patch(
     *     path="/servers/{server_id}/disks/mounts",
     *     summary="Edit a saved mount entry",
     *     description="Replaces one entry in the saved fstab file. The mount point must stay the same and must be under /mnt, /srv or /media. The change is used on the next boot. Only users with the server configure right can use this call.",
     *     tags={"Servers"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="server_id",
     *         in="path",
     *         required=true,
     *         description="Server identifier",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"mount_point", "device", "fs_type", "options"},
     *
     *             @OA\Property(property="mount_point", type="string", example="/mnt/backups"),
     *             @OA\Property(property="device", type="string", example="/dev/sdb1"),
     *             @OA\Property(property="fs_type", type="string", enum={"ext2", "ext3", "ext4", "xfs", "btrfs", "vfat", "tmpfs", "nfs", "nfs4"}, example="ext4"),
     *             @OA\Property(property="options", type="string", example="defaults,noatime")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Mount entry updated",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="Mount entry updated. It will be used on the next boot."),
     *             @OA\Property(property="mount_point", type="string", example="/mnt/backups"),
     *             @OA\Property(property="device", type="string", example="/dev/sdb1")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Server not found"),
     *     @OA\Response(response=422, description="Invalid mount entry"),
     *     @OA\Response(response=500, description="Daemon unavailable")
     * )
     */
    public function editMount(string $server_id, Request $request): JsonResponse
    {
        $server = $this->findServer($server_id);
        $this->authorize('manageDisks', $server);

        $validated = $request->validate([
            'mount_point' => ['required', 'string', 'regex:#^/(?:mnt|srv|media)/[A-Za-z0-9._-]+(?:/[A-Za-z0-9._-]+)*$#'],
            'device' => ['required', 'string', 'regex:/^(?:\/dev\/[A-Za-z0-9._-]+|UUID=[A-Za-z0-9-]+|LABEL=[A-Za-z0-9._-]+)$/'],
            'fs_type' => ['required', 'string', 'in:'.implode(',', self::FS_TYPES)],
            'options' => ['present', 'nullable', 'string'],
        ]);

        $options = trim((string) $validated['options']) === '' ? 'defaults' : $validated['options'];

        foreach (explode(',', $options) as $option) {
            if (! in_array($option, self::MOUNT_OPTIONS, true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'One of the mount options is not allowed.',
                ], 422);
            }
        }

        try {
            $result = $this->daemon->send('server.mount-edit', [
                'device' => $validated['device'],
                'mount_point' => $validated['mount_point'],
                'fs_type' => $validated['fs_type'],
                'options' => $options,
            ]);
        } catch (\Throwable) {
            return response()->json([
                'success' => false,
                'message' => 'Could not update the mount entry.',
            ], 500);
        }

        if (! ($result['success'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => $result['error'] ?? 'Could not update the mount entry.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Mount entry updated. It will be used on the next boot.',
            'mount_point' => $validated['mount_point'],
            'device' => $validated['device'],
        ]);
    }

    /**
     * Add one partition to an unused disk.
     *
     * @OA\Post(
     *     path="/servers/{server_id}/disks/partitions",
     *     summary="Create a partition on an unused disk",
     *     description="Appends one partition with sfdisk through the Go daemon. The disk must be unused, the device must be a whole disk and confirm must be true. Format the new partition before adding a mount entry. Only users with the server configure right can use this call.",
     *     tags={"Servers"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="server_id",
     *         in="path",
     *         required=true,
     *         description="Server identifier",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"device", "start", "size", "confirm"},
     *
     *             @OA\Property(property="device", type="string", example="/dev/sdb"),
     *             @OA\Property(property="start", type="string", example="1M"),
     *             @OA\Property(property="size", type="string", example="10G"),
     *             @OA\Property(property="confirm", type="boolean", example=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Partition created",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="Partition created. Format it before adding a mount entry."),
     *             @OA\Property(property="device", type="string", example="/dev/sdb")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Server not found"),
     *     @OA\Response(response=422, description="Invalid disk, size or missing confirm"),
     *     @OA\Response(response=500, description="Daemon unavailable")
     * )
     */
    public function createPartition(string $server_id, Request $request): JsonResponse
    {
        $server = $this->findServer($server_id);
        $this->authorize('manageDisks', $server);

        $validated = $request->validate([
            'device' => ['required', 'string', 'regex:#^/dev/(?:sd[a-z]|vd[a-z]|nvme[0-9]+n[0-9]+|mmcblk[0-9]+)$#'],
            'start' => ['required', 'string', 'regex:/^[0-9]+[MGT]$/'],
            'size' => ['required', 'string', 'regex:/^[0-9]+[MGT]$/'],
            'confirm' => ['required', 'accepted'],
        ]);

        try {
            $result = $this->daemon->send('server.partition-create', [
                'device' => $validated['device'],
                'start' => $validated['start'],
                'size' => $validated['size'],
                'confirm' => 'yes',
            ]);
        } catch (\Throwable) {
            return response()->json([
                'success' => false,
                'message' => 'Could not create the partition.',
            ], 500);
        }

        if (! ($result['success'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => $result['error'] ?? 'Could not create the partition.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Partition created. Format it before adding a mount entry.',
            'device' => $validated['device'],
        ]);
    }

    /**
     * Mount one saved entry now.
     *
     * @OA\Post(
     *     path="/servers/{server_id}/disks/mounts/apply",
     *     summary="Apply a saved mount entry now",
     *     description="Mounts one saved fstab entry through the Go daemon. The mount point must be under /mnt, /srv or /media and may not use dot folders. Only users with the server configure right can use this call.",
     *     tags={"Servers"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="server_id",
     *         in="path",
     *         required=true,
     *         description="Server identifier",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"mount_point"},
     *
     *             @OA\Property(property="mount_point", type="string", example="/mnt/backups")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Mount applied",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="Mount applied now."),
     *             @OA\Property(property="mount_point", type="string", example="/mnt/backups")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Server not found"),
     *     @OA\Response(response=422, description="Invalid mount point or daemon error"),
     *     @OA\Response(response=500, description="Daemon unavailable")
     * )
     */
    public function applyMount(string $server_id, Request $request): JsonResponse
    {
        $server = $this->findServer($server_id);
        $this->authorize('manageDisks', $server);

        $validated = $request->validate([
            'mount_point' => ['required', 'string', 'regex:#^/(?:mnt|srv|media)/[A-Za-z0-9._-]+(?:/[A-Za-z0-9._-]+)*$#'],
        ]);

        if (! $this->validMountPoint($validated['mount_point'])) {
            return response()->json([
                'success' => false,
                'message' => 'Use a mount point under /mnt, /srv or /media.',
            ], 422);
        }

        try {
            $result = $this->daemon->send('server.mount-apply', ['mount_point' => $validated['mount_point']]);
        } catch (\Throwable) {
            return response()->json([
                'success' => false,
                'message' => 'Could not apply the mount.',
            ], 500);
        }

        if (! ($result['success'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => $result['error'] ?? 'Could not apply the mount.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Mount applied now.',
            'mount_point' => $validated['mount_point'],
        ]);
    }

    /**
     * Remove one saved mount entry.
     *
     * @OA\Post(
     *     path="/servers/{server_id}/disks/mounts/remove",
     *     summary="Remove a saved mount entry",
     *     description="Removes one saved fstab entry through the Go daemon and keeps the old fstab as a backup. The mount point must be under /mnt, /srv or /media and may not use dot folders. Only users with the server configure right can use this call.",
     *     tags={"Servers"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="server_id",
     *         in="path",
     *         required=true,
     *         description="Server identifier",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"mount_point"},
     *
     *             @OA\Property(property="mount_point", type="string", example="/mnt/backups")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Mount entry removed",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="Mount entry removed. The old fstab is kept as a backup."),
     *             @OA\Property(property="mount_point", type="string", example="/mnt/backups")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Server not found"),
     *     @OA\Response(response=422, description="Invalid mount point or daemon error"),
     *     @OA\Response(response=500, description="Daemon unavailable")
     * )
     */
    public function removeMount(string $server_id, Request $request): JsonResponse
    {
        $server = $this->findServer($server_id);
        $this->authorize('manageDisks', $server);

        $validated = $request->validate([
            'mount_point' => ['required', 'string', 'regex:#^/(?:mnt|srv|media)/[A-Za-z0-9._-]+(?:/[A-Za-z0-9._-]+)*$#'],
        ]);

        if (! $this->validMountPoint($validated['mount_point'])) {
            return response()->json([
                'success' => false,
                'message' => 'Use a mount point under /mnt, /srv or /media.',
            ], 422);
        }

        try {
            $result = $this->daemon->send('server.mount-remove', ['mount_point' => $validated['mount_point']]);
        } catch (\Throwable) {
            return response()->json([
                'success' => false,
                'message' => 'Could not remove the mount entry.',
            ], 500);
        }

        if (! ($result['success'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => $result['error'] ?? 'Could not remove the mount entry.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Mount entry removed. The old fstab is kept as a backup.',
            'mount_point' => $validated['mount_point'],
        ]);
    }

    /**
     * Restore the saved fstab backup.
     *
     * @OA\Post(
     *     path="/servers/{server_id}/disks/mounts/backup-restore",
     *     summary="Restore the saved fstab backup",
     *     description="Puts back the last saved fstab copy through the Go daemon. This undoes saved mount changes. Only users with the server configure right can use this call.",
     *     tags={"Servers"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="server_id",
     *         in="path",
     *         required=true,
     *         description="Server identifier",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="fstab backup restored",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="The previous fstab was restored.")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Server not found"),
     *     @OA\Response(response=422, description="No fstab backup or daemon error"),
     *     @OA\Response(response=500, description="Daemon unavailable")
     * )
     */
    public function restoreBackup(string $server_id): JsonResponse
    {
        $server = $this->findServer($server_id);
        $this->authorize('manageDisks', $server);

        try {
            $result = $this->daemon->send('server.mount-backup-restore');
        } catch (\Throwable) {
            return response()->json([
                'success' => false,
                'message' => 'Could not restore the fstab backup.',
            ], 500);
        }

        if (! ($result['success'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => $result['error'] ?? 'Could not restore the fstab backup.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'The previous fstab was restored.',
        ]);
    }

    private function validMountPoint(string $mountPoint): bool
    {
        $parts = explode('/', trim($mountPoint, '/'));

        return ! in_array('.', $parts, true) && ! in_array('..', $parts, true);
    }

    private function findServer(string $server_id): Server
    {
        $server = Server::where('server_id', $server_id)->where('status', 1)->first();

        if (! $server) {
            abort(404, 'Server not found');
        }

        return $server;
    }
}
