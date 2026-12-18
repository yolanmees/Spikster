# Backups

Backups protect sites, files and databases. Spikster runs on demand and scheduled backups as background jobs.

## Create a backup

Open a site and start a full backup. You can also select several sites in the site list and run a bulk backup. The bulk job appears in **Tasks** with progress and a cancel option.

## Restore

The panel can restore:

- A full site backup
- Selected files
- A database dump, including a point in time restore
- A backup onto another site on the same server or on a different managed server

A preview shows what a backup contains before you restore it. Restores never overwrite files without a conflict check.

## Backup files

Backups live on the managed server. Keep a second copy off the server if you need protection against disk failure. Backup storage locations support local, S3, FTP and SFTP in BackupStorageLocation and StorageLocationManager.

## Good habits

- Schedule backups before deploys and PHP upgrades.
- Test a restore on a staging site.
- Keep the backup password and any remote credentials in your password manager, never in site code.
