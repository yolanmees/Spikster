<?php

namespace App\Livewire\Server;

use App\Models\Server;
use App\Services\DaemonService;
use Livewire\Component;

class MountManager extends Component
{
    private const TYPES = ['ext2', 'ext3', 'ext4', 'xfs', 'btrfs', 'vfat', 'tmpfs', 'nfs', 'nfs4'];

    private const OPTIONS = [
        'defaults', 'rw', 'ro', 'noauto', 'nosuid', 'nodev', 'noexec',
        'atime', 'noatime', 'relatime', '_netdev',
    ];

    public string $serverId;

    public array $mounts = [];

    public bool $backupAvailable = false;

    public string $device = '';

    public string $mountPoint = '';

    public string $fsType = 'ext4';

    public string $options = 'defaults';

    public ?string $message = null;

    public ?string $error = null;

    public function mount(string $server_id): void
    {
        $this->serverId = $server_id;
        $this->refresh();
    }

    public function refresh(): void
    {
        $server = Server::where('server_id', $this->serverId)->first();

        $this->backupAvailable = false;

        if (! $server) {
            $this->mounts = [];
            $this->error = 'Server not found.';

            return;
        }

        try {
            $result = app(DaemonService::class)->send('server.mount-list');
            $decoded = json_decode((string) ($result['output'] ?? ''), true);

            if (! ($result['success'] ?? false) || ! is_array($decoded) || ! is_array($decoded['mounts'] ?? null)) {
                $this->mounts = [];
                $this->error = 'Could not read the mount entries.';

                return;
            }

            $this->mounts = array_values($decoded['mounts']);
            $this->backupAvailable = (bool) ($decoded['backup_available'] ?? false);
        } catch (\Throwable) {
            $this->mounts = [];
            $this->error = 'Could not read the mount entries.';
        }
    }

    public function addMount(): void
    {
        $this->message = null;
        $this->error = null;

        $deviceOk = (bool) preg_match('/^(?:\/dev\/[A-Za-z0-9._-]+|UUID=[A-Za-z0-9-]+|LABEL=[A-Za-z0-9._-]+)$/', $this->device);

        if (! $deviceOk) {
            $this->error = 'Use a device such as /dev/sdb1, UUID or LABEL.';

            return;
        }

        if (! $this->validMountPoint($this->mountPoint)) {
            $this->error = 'Use a mount point under /mnt, /srv or /media.';

            return;
        }

        if (! in_array($this->fsType, self::TYPES, true)) {
            $this->error = 'Choose a supported file system.';

            return;
        }

        $options = trim($this->options) === '' ? 'defaults' : $this->options;

        foreach (explode(',', $options) as $option) {
            if (! preg_match('/^[a-z][a-z0-9_=-]*$/', $option) || ! in_array($option, self::OPTIONS, true)) {
                $this->error = 'One of the mount options is not allowed.';

                return;
            }
        }

        try {
            $result = app(DaemonService::class)->send('server.mount-add', [
                'device' => $this->device,
                'mount_point' => $this->mountPoint,
                'fs_type' => $this->fsType,
                'options' => $options,
            ]);
        } catch (\Throwable $exception) {
            $this->error = 'Could not add the mount entry.';

            return;
        }

        if (! ($result['success'] ?? false)) {
            $this->error = $result['error'] ?? 'Could not add the mount entry.';

            return;
        }

        $this->message = 'Mount entry added. It will be used on the next boot.';
        $this->device = '';
        $this->mountPoint = '';
        $this->options = 'defaults';
        $this->fsType = 'ext4';
        $this->refresh();
    }

    public function applyMount(string $mountPoint): void
    {
        $this->message = null;
        $this->error = null;

        if (! $this->validMountPoint($mountPoint)) {
            $this->error = 'Use a mount point under /mnt, /srv or /media.';

            return;
        }

        try {
            $result = app(DaemonService::class)->send('server.mount-apply', ['mount_point' => $mountPoint]);
        } catch (\Throwable) {
            $this->error = 'Could not apply the mount.';

            return;
        }

        if (! ($result['success'] ?? false)) {
            $this->error = $result['error'] ?? 'Could not apply the mount.';

            return;
        }

        $this->message = 'Mount applied now.';
        $this->refresh();
    }

    public function removeMount(string $mountPoint): void
    {
        $this->message = null;
        $this->error = null;

        if (! $this->validMountPoint($mountPoint)) {
            $this->error = 'Use a mount point under /mnt, /srv or /media.';

            return;
        }

        try {
            $result = app(DaemonService::class)->send('server.mount-remove', ['mount_point' => $mountPoint]);
        } catch (\Throwable) {
            $this->error = 'Could not remove the mount entry.';

            return;
        }

        if (! ($result['success'] ?? false)) {
            $this->error = $result['error'] ?? 'Could not remove the mount entry.';

            return;
        }

        $this->message = 'Mount entry removed. The old fstab is kept as a backup.';
        $this->refresh();
    }

    public function restoreBackup(): void
    {
        $this->message = null;
        $this->error = null;

        try {
            $result = app(DaemonService::class)->send('server.mount-backup-restore');
        } catch (\Throwable) {
            $this->error = 'Could not restore the fstab backup.';

            return;
        }

        if (! ($result['success'] ?? false)) {
            $this->error = $result['error'] ?? 'Could not restore the fstab backup.';

            return;
        }

        $this->message = 'The previous fstab was restored.';
        $this->refresh();
    }

    private function validMountPoint(string $mountPoint): bool
    {
        if (! (bool) preg_match('#^/(?:mnt|srv|media)/[A-Za-z0-9._-]+(?:/[A-Za-z0-9._-]+)*$#', $mountPoint)) {
            return false;
        }

        $parts = explode('/', trim($mountPoint, '/'));

        return ! in_array('.', $parts, true) && ! in_array('..', $parts, true);
    }

    public function render()
    {
        return view('livewire.server.mount-manager');
    }
}
