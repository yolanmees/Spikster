<?php

namespace App\Http\Controllers;

use App\Models\Backup;
use App\Models\BackupSchedule;
use App\Models\BackupStorageLocation;
use App\Models\Site;
use App\Services\BackupService;
use App\Services\PointInTimeRestoreService;
use App\Services\RestoreAllSitesService;
use App\Services\RestoreFromRemoteServerService;
use App\Services\RestoreToOtherServerService;
use App\Services\RestoreToSiteService;
use App\Services\SiteService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * @OA\Tag(
 *     name="Backups",
 *     description="Backup and restore management"
 * )
 */
class BackupController extends Controller
{
    protected BackupService $backupService;

    protected SiteService $siteService;

    protected RestoreAllSitesService $restoreAllService;

    protected RestoreToSiteService $restoreToSiteService;

    protected PointInTimeRestoreService $pointInTimeRestoreService;

    protected RestoreToOtherServerService $restoreToOtherServerService;

    protected RestoreFromRemoteServerService $restoreFromRemoteServerService;

    public function __construct(BackupService $backupService, SiteService $siteService, RestoreAllSitesService $restoreAllService, RestoreToSiteService $restoreToSiteService, PointInTimeRestoreService $pointInTimeRestoreService, RestoreToOtherServerService $restoreToOtherServerService, RestoreFromRemoteServerService $restoreFromRemoteServerService)
    {
        $this->backupService = $backupService;
        $this->siteService = $siteService;
        $this->restoreAllService = $restoreAllService;
        $this->restoreToSiteService = $restoreToSiteService;
        $this->pointInTimeRestoreService = $pointInTimeRestoreService;
        $this->restoreToOtherServerService = $restoreToOtherServerService;
        $this->restoreFromRemoteServerService = $restoreFromRemoteServerService;
    }

    /**
     * @OA\Get(
     *     path="/api/sites/{site_id}/backups",
     *     tags={"Backups"},
     *     summary="List all backups for a site",
     *
     *     @OA\Parameter(
     *         name="site_id",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(response=200, description="List of backups"),
     *     @OA\Response(response=404, description="Site not found")
     * )
     */
    public function index(string $siteId): JsonResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageBackups', $site);

        $backups = Backup::where('site_id', $site->site_id)
            ->with(['backupSchedule', 'server'])
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return response()->json($backups);
    }

    /**
     * @OA\Post(
     *     path="/api/sites/{site_id}/backups/full",
     *     tags={"Backups"},
     *     summary="Create a full backup",
     *
     *     @OA\Parameter(
     *         name="site_id",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\RequestBody(
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="include_database", type="boolean", example=true),
     *             @OA\Property(property="include_files", type="boolean", example=true),
     *             @OA\Property(property="include_email", type="boolean", example=false),
     *             @OA\Property(property="encrypt", type="boolean", example=false),
     *             @OA\Property(property="password", type="string", format="password", example="a-strong-backup-password", description="Required when encrypt is true"),
     *             @OA\Property(property="storage_location", type="string", example="local")
     *         )
     *     ),
     *
     *     @OA\Response(response=202, description="Backup queued"),
     *     @OA\Response(response=404, description="Site not found")
     * )
     */
    public function createFullBackup(Request $request, string $siteId): JsonResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageBackups', $site);

        $validator = Validator::make($request->all(), [
            'include_database' => 'boolean',
            'include_files' => 'boolean',
            'include_email' => 'boolean',
            'encrypt' => 'boolean',
            'password' => 'nullable|string|min:8|max:255',
            'storage_location' => 'string|in:local,s3,ftp,sftp',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $backup = $this->backupService->createFullBackup($site, $request->all());

        return response()->json([
            'message' => 'Full backup queued successfully',
            'backup' => $backup,
        ], 202);
    }

    /**
     * @OA\Post(
     *     path="/api/sites/{site_id}/backups/incremental",
     *     tags={"Backups"},
     *     summary="Create an incremental backup",
     *
     *     @OA\Parameter(
     *         name="site_id",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(response=202, description="Incremental backup queued"),
     *     @OA\Response(response=404, description="Site not found")
     * )
     */
    public function createIncrementalBackup(Request $request, string $siteId): JsonResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageBackups', $site);

        $backup = $this->backupService->createIncrementalBackup($site, $request->all());

        return response()->json([
            'message' => 'Incremental backup queued successfully',
            'backup' => $backup,
        ], 202);
    }

    /**
     * @OA\Post(
     *     path="/api/sites/{site_id}/backups/database",
     *     tags={"Backups"},
     *     summary="Create a database-only backup",
     *
     *     @OA\Parameter(
     *         name="site_id",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(response=202, description="Database backup queued")
     * )
     */
    public function createDatabaseBackup(Request $request, string $siteId): JsonResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageBackups', $site);

        $backup = $this->backupService->createDatabaseBackup($site, $request->all());

        return response()->json([
            'message' => 'Database backup queued successfully',
            'backup' => $backup,
        ], 202);
    }

    /**
     * @OA\Get(
     *     path="/api/sites/{site_id}/backups/{backup_id}",
     *     tags={"Backups"},
     *     summary="Get backup details",
     *
     *     @OA\Parameter(
     *         name="site_id",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Parameter(
     *         name="backup_id",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(response=200, description="Backup details"),
     *     @OA\Response(response=404, description="Backup not found")
     * )
     */
    public function show(string $siteId, string $backupId): JsonResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageBackups', $site);
        $backup = Backup::where('site_id', $siteId)
            ->with(['site', 'server', 'backupSchedule'])
            ->findOrFail($backupId);

        return response()->json($backup);
    }

    /**
     * @OA\Post(
     *     path="/api/sites/{site_id}/backups/{backup_id}/restore",
     *     tags={"Backups"},
     *     summary="Restore a backup",
     *
     *     @OA\Parameter(
     *         name="site_id",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Parameter(
     *         name="backup_id",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\RequestBody(
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="restore_database", type="boolean", example=true, description="Restore the database dump when present"),
     *             @OA\Property(property="restore_files", type="boolean", example=true, description="Restore the site files when present"),
     *             @OA\Property(property="restore_email", type="boolean", example=false),
     *             @OA\Property(property="password", type="string", format="password", example="a-strong-backup-password", description="Required to restore an encrypted backup")
     *         )
     *     ),
     *
     *     @OA\Response(response=202, description="Restore queued"),
     *     @OA\Response(response=400, description="Backup cannot be restored"),
     *     @OA\Response(response=404, description="Backup not found")
     * )
     */
    public function restore(Request $request, string $siteId, string $backupId): JsonResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageBackups', $site);
        $backup = Backup::where('site_id', $siteId)->findOrFail($backupId);

        $validator = Validator::make($request->all(), [
            'restore_database' => 'boolean',
            'restore_files' => 'boolean',
            'restore_email' => 'boolean',
            'password' => 'nullable|string|min:8|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        if ($request->exists('restore_database') && $request->exists('restore_files')
            && ! $request->boolean('restore_database') && ! $request->boolean('restore_files')) {
            return response()->json(['message' => 'Pick files or the database to restore'], 422);
        }

        $success = $this->backupService->restoreBackup($backup, $request->all());

        if (! $success) {
            return response()->json([
                'message' => 'Backup cannot be restored',
            ], 400);
        }

        return response()->json([
            'message' => 'Backup restore queued successfully',
        ], 202);
    }

    /**
     * @OA\Post(
     *     path="/api/backups/restore-all",
     *     tags={"Backups"},
     *     summary="Restore the newest backup of every site",
     *     description="Only sites you can manage are restored. Sites without a usable backup are skipped.",
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"confirm"},
     *
     *             @OA\Property(property="confirm", type="boolean", example=true),
     *             @OA\Property(property="restore_files", type="boolean", example=true),
     *             @OA\Property(property="restore_database", type="boolean", example=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=202, description="Restore results per site"),
     *     @OA\Response(response=422, description="Confirmation or selection missing")
     * )
     */
    public function restoreAll(Request $request): JsonResponse
    {
        $this->authorize('backup.view');

        $data = $request->validate([
            'confirm' => ['required', 'accepted'],
            'restore_files' => ['boolean'],
            'restore_database' => ['boolean'],
        ]);

        $restoreFiles = array_key_exists('restore_files', $data) ? (bool) $data['restore_files'] : true;
        $restoreDatabase = array_key_exists('restore_database', $data) ? (bool) $data['restore_database'] : true;

        if (! $restoreFiles && ! $restoreDatabase) {
            return response()->json(['message' => 'Pick files or the database to restore'], 422);
        }

        $outcome = $this->restoreAllService->restoreAll(auth()->user(), $restoreFiles, $restoreDatabase);

        return response()->json([
            'message' => "Queued restore for {$outcome['queued']} sites. Skipped {$outcome['skipped']}.",
            'queued' => $outcome['queued'],
            'skipped' => $outcome['skipped'],
            'results' => $outcome['results'],
        ], 202);
    }

    /**
     * @OA\Post(
     *     path="/api/backups/point-in-time",
     *     tags={"Backups"},
     *     summary="Restore a database to a chosen time",
     *     description="The newest finished database backup made at or before the chosen time is queued. With replay_logs set, database logs replay from the backup to that exact second. Site files are not restored.",
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"confirm", "site_id", "target_time"},
     *
     *             @OA\Property(property="confirm", type="boolean", example=true),
     *             @OA\Property(property="site_id", type="string", format="uuid", example="ste_abc123"),
     *             @OA\Property(property="target_time", type="string", format="date-time", example="2026-12-05T12:00:30"),
     *             @OA\Property(property="replay_logs", type="boolean", example=true, description="Replay database logs to the exact second. Binary logging must be on."),
     *             @OA\Property(property="password", type="string", format="password", example="a-strong-backup-password")
     *         )
     *     ),
     *
     *     @OA\Response(response=202, description="Database restore queued"),
     *     @OA\Response(response=400, description="No usable backup at that time"),
     *     @OA\Response(response=403, description="Site not allowed"),
     *     @OA\Response(response=422, description="Confirmation or time missing")
     * )
     */
    public function pointInTimeRestore(Request $request): JsonResponse
    {
        $data = $request->validate([
            'confirm' => ['required', 'accepted'],
            'site_id' => ['required', 'string'],
            'target_time' => ['required', 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s'],
            'replay_logs' => ['sometimes', 'boolean'],
            'password' => ['nullable', 'string', 'min:8', 'max:255'],
        ]);

        $site = Site::where('site_id', $data['site_id'])->firstOrFail();
        $this->authorize('manageBackups', $site);

        $format = substr_count($data['target_time'], ':') === 2 ? '!Y-m-d\TH:i:s' : '!Y-m-d\TH:i';
        try {
            $target = Carbon::createFromFormat($format, $data['target_time']);
        } catch (\Throwable) {
            return response()->json(['message' => 'Pick a valid date and time'], 422);
        }
        if (! $target || $target->format(ltrim($format, '!')) !== $data['target_time']) {
            return response()->json(['message' => 'Pick a valid date and time'], 422);
        }

        $replayLogs = (bool) ($data['replay_logs'] ?? false);
        $queued = $this->pointInTimeRestoreService->restore(
            auth()->user(), $site, $target, (string) ($data['password'] ?? ''), $replayLogs
        );

        if (! $queued) {
            return response()->json(['message' => 'No database backup can be restored at that time'], 400);
        }

        $message = "Database restore queued for {$site->domain}";
        if ($replayLogs) {
            $message .= ' with log replay to '.$target->format('Y-m-d H:i:s');
        }

        return response()->json([
            'message' => $message,
            'site_id' => (string) $site->site_id,
        ], 202);
    }

    /**
     * @OA\Post(
     *     path="/api/backups/{backup_id}/restore-to-site",
     *     tags={"Backups"},
     *     summary="Restore a backup onto another site",
     *     description="The target site must be on the same server and you must manage both sites.",
     *
     *     @OA\Parameter(
     *         name="backup_id",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"confirm", "target_site_id"},
     *
     *             @OA\Property(property="confirm", type="boolean", example=true),
     *             @OA\Property(property="target_site_id", type="string", format="uuid", example="ste_abc123"),
     *             @OA\Property(property="restore_files", type="boolean", example=true),
     *             @OA\Property(property="restore_database", type="boolean", example=true),
     *             @OA\Property(property="password", type="string", format="password", example="a-strong-backup-password")
     *         )
     *     ),
     *
     *     @OA\Response(response=202, description="Restore queued on the target site"),
     *     @OA\Response(response=400, description="Backup cannot be restored to that site"),
     *     @OA\Response(response=404, description="Backup or target site not found"),
     *     @OA\Response(response=422, description="Confirmation or selection missing")
     * )
     */
    public function restoreToSite(Request $request, string $backupId): JsonResponse
    {
        $data = $request->validate([
            'confirm' => ['required', 'accepted'],
            'target_site_id' => ['required', 'string'],
            'restore_files' => ['boolean'],
            'restore_database' => ['boolean'],
            'password' => ['nullable', 'string', 'min:8', 'max:255'],
        ]);

        $backup = Backup::findOrFail($backupId);
        $this->authorize('manageBackups', $backup->site);
        $target = Site::where('site_id', $data['target_site_id'])->firstOrFail();
        $this->authorize('manageBackups', $target);

        $restoreFiles = array_key_exists('restore_files', $data) ? (bool) $data['restore_files'] : true;
        $restoreDatabase = array_key_exists('restore_database', $data) ? (bool) $data['restore_database'] : true;

        if (! $restoreFiles && ! $restoreDatabase) {
            return response()->json(['message' => 'Pick files or the database to restore'], 422);
        }

        $queued = $this->restoreToSiteService->restore(
            $backup,
            $target,
            $restoreFiles,
            $restoreDatabase,
            (string) ($data['password'] ?? ''),
            auth()->user()
        );

        if (! $queued) {
            return response()->json(['message' => 'Backup cannot be restored to that site'], 400);
        }

        return response()->json([
            'message' => "Backup restore queued for {$target->domain}",
            'target_site_id' => (string) $target->site_id,
        ], 202);
    }

    /**
     * @OA\Post(
     *     path="/api/backups/{backup_id}/restore-to-other-server",
     *     tags={"Backups"},
     *     summary="Restore a backup to a site on another server",
     *
     *     @OA\Parameter(
     *         name="backup_id",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"confirm", "target_site_id"},
     *
     *             @OA\Property(property="confirm", type="boolean"),
     *             @OA\Property(property="target_site_id", type="string", format="uuid"),
     *             @OA\Property(property="restore_files", type="boolean"),
     *             @OA\Property(property="restore_database", type="boolean"),
     *             @OA\Property(property="password", type="string")
     *         )
     *     ),
     *
     *     @OA\Response(response=202, description="Restore queued"),
     *     @OA\Response(response=400, description="Restore not possible"),
     *     @OA\Response(response=404, description="Backup or site not found")
     * )
     */
    public function restoreToOtherServer(Request $request, string $backupId): JsonResponse
    {
        $data = $request->validate([
            'confirm' => ['required', 'accepted'],
            'target_site_id' => ['required', 'string'],
            'restore_files' => ['boolean'],
            'restore_database' => ['boolean'],
            'password' => ['nullable', 'string', 'min:8', 'max:255'],
        ]);

        $backup = Backup::findOrFail($backupId);
        $this->authorize('manageBackups', $backup->site);
        $target = Site::where('site_id', $data['target_site_id'])->firstOrFail();
        $this->authorize('manageBackups', $target);

        $restoreFiles = array_key_exists('restore_files', $data) ? (bool) $data['restore_files'] : true;
        $restoreDatabase = array_key_exists('restore_database', $data) ? (bool) $data['restore_database'] : true;

        if (! $restoreFiles && ! $restoreDatabase) {
            return response()->json(['message' => 'Pick files or the database to restore'], 422);
        }

        $queued = $this->restoreToOtherServerService->restore(
            $backup,
            $target,
            $restoreFiles,
            $restoreDatabase,
            (string) ($data['password'] ?? ''),
            auth()->user()
        );

        if (! $queued) {
            return response()->json(['message' => 'Backup cannot be restored to that server'], 400);
        }

        return response()->json([
            'message' => "Backup restore queued for {$target->domain}",
            'target_site_id' => (string) $target->site_id,
        ], 202);
    }

    /**
     * @OA\Post(
     *     path="/api/backups/{backup_id}/restore-from-remote-server",
     *     tags={"Backups"},
     *     summary="Restore a remote backup onto a site on a third server",
     *
     *     @OA\Parameter(
     *         name="backup_id",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"confirm", "target_site_id"},
     *
     *             @OA\Property(property="confirm", type="boolean"),
     *             @OA\Property(property="target_site_id", type="string", format="uuid"),
     *             @OA\Property(property="restore_files", type="boolean"),
     *             @OA\Property(property="restore_database", type="boolean"),
     *             @OA\Property(property="password", type="string")
     *         )
     *     ),
     *
     *     @OA\Response(response=202, description="Restore queued"),
     *     @OA\Response(response=400, description="Restore not possible"),
     *     @OA\Response(response=404, description="Backup or site not found")
     * )
     */
    public function restoreFromRemoteServer(Request $request, string $backupId): JsonResponse
    {
        $data = $request->validate([
            'confirm' => ['required', 'accepted'],
            'target_site_id' => ['required', 'string'],
            'restore_files' => ['boolean'],
            'restore_database' => ['boolean'],
            'password' => ['nullable', 'string', 'min:8', 'max:255'],
        ]);

        $backup = Backup::findOrFail($backupId);
        $this->authorize('manageBackups', $backup->site);
        $target = Site::where('site_id', $data['target_site_id'])->firstOrFail();
        $this->authorize('manageBackups', $target);

        $restoreFiles = array_key_exists('restore_files', $data) ? (bool) $data['restore_files'] : true;
        $restoreDatabase = array_key_exists('restore_database', $data) ? (bool) $data['restore_database'] : true;

        if (! $restoreFiles && ! $restoreDatabase) {
            return response()->json(['message' => 'Pick files or the database to restore'], 422);
        }

        $queued = $this->restoreFromRemoteServerService->restore(
            $backup,
            $target,
            $restoreFiles,
            $restoreDatabase,
            (string) ($data['password'] ?? ''),
            auth()->user()
        );

        if (! $queued) {
            return response()->json(['message' => 'Backup cannot be restored to that server'], 400);
        }

        return response()->json([
            'message' => "Backup restore queued for {$target->domain}",
            'target_site_id' => (string) $target->site_id,
        ], 202);
    }

    /**
     * @OA\Get(
     *     path="/api/sites/{site_id}/backups/{backup_id}/download",
     *     tags={"Backups"},
     *     summary="Download a backup",
     *
     *     @OA\Parameter(
     *         name="site_id",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Parameter(
     *         name="backup_id",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(response=200, description="Backup file"),
     *     @OA\Response(response=404, description="Backup not found")
     * )
     */
    public function download(string $siteId, string $backupId): JsonResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageBackups', $site);
        $backup = Backup::where('site_id', $siteId)->findOrFail($backupId);

        $filepath = $this->backupService->downloadBackup($backup);

        if (! $filepath) {
            return response()->json([
                'message' => 'Backup file not available for download',
            ], 404);
        }

        return response()->json([
            'download_url' => route('backups.download.file', ['backup' => $backupId]),
            'filepath' => $filepath,
            'filename' => $backup->filename,
            'size' => $backup->getFormattedSize(),
        ]);
    }

    /**
     * @OA\Delete(
     *     path="/api/sites/{site_id}/backups/{backup_id}",
     *     tags={"Backups"},
     *     summary="Delete a backup",
     *
     *     @OA\Parameter(
     *         name="site_id",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Parameter(
     *         name="backup_id",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Parameter(
     *         name="delete_file",
     *         in="query",
     *         required=false,
     *
     *         @OA\Schema(type="boolean", default=false)
     *     ),
     *
     *     @OA\Response(response=200, description="Backup deleted"),
     *     @OA\Response(response=404, description="Backup not found")
     * )
     */
    public function destroy(Request $request, string $siteId, string $backupId): JsonResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageBackups', $site);
        $backup = Backup::where('site_id', $siteId)->findOrFail($backupId);

        $deleteFile = $request->boolean('delete_file', false);
        $this->backupService->deleteBackup($backup, $deleteFile);

        return response()->json([
            'message' => 'Backup deleted successfully',
        ]);
    }

    /**
     * @OA\Get(
     *     path="/api/sites/{site_id}/backups/stats",
     *     tags={"Backups"},
     *     summary="Get backup statistics for a site",
     *
     *     @OA\Parameter(
     *         name="site_id",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(response=200, description="Backup statistics")
     * )
     */
    public function stats(string $siteId): JsonResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageBackups', $site);

        $stats = $this->backupService->getBackupStats($site);

        return response()->json($stats);
    }

    // ========================================
    // Backup Schedules
    // ========================================

    /**
     * @OA\Get(
     *     path="/api/sites/{site_id}/backup-schedules",
     *     tags={"Backups"},
     *     summary="List backup schedules for a site",
     *
     *     @OA\Parameter(
     *         name="site_id",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(response=200, description="List of backup schedules")
     * )
     */
    public function listSchedules(string $siteId): JsonResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageBackups', $site);

        $schedules = BackupSchedule::where('site_id', $site->site_id)
            ->with('backups')
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json($schedules);
    }

    /**
     * @OA\Post(
     *     path="/api/sites/{site_id}/backup-schedules",
     *     tags={"Backups"},
     *     summary="Create a backup schedule",
     *
     *     @OA\Parameter(
     *         name="site_id",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"name", "type", "frequency"},
     *
     *             @OA\Property(property="name", type="string", example="Daily Full Backup"),
     *             @OA\Property(property="type", type="string", enum={"full", "incremental", "database", "files"}),
     *             @OA\Property(property="frequency", type="string", enum={"daily", "weekly", "monthly", "custom"}),
     *             @OA\Property(property="time", type="string", example="02:00"),
     *             @OA\Property(property="day_of_week", type="integer", example=0),
     *             @OA\Property(property="day_of_month", type="integer", example=1),
     *             @OA\Property(property="cron_expression", type="string"),
     *             @OA\Property(property="storage_locations", type="array", @OA\Items(type="string")),
     *             @OA\Property(property="is_encrypted", type="boolean", example=false),
     *             @OA\Property(property="retention_count", type="integer", example=10),
     *             @OA\Property(property="retention_days", type="integer", example=30),
     *             @OA\Property(property="is_active", type="boolean", example=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=201, description="Backup schedule created"),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function createSchedule(Request $request, string $siteId): JsonResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageBackups', $site);

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'type' => 'required|in:full,incremental,database,files',
            'frequency' => 'required|in:daily,weekly,monthly,custom',
            'time' => 'nullable|string',
            'day_of_week' => 'nullable|integer|min:0|max:6',
            'day_of_month' => 'nullable|integer|min:1|max:31',
            'cron_expression' => 'nullable|string',
            'storage_locations' => 'nullable|array',
            'is_encrypted' => 'boolean',
            'retention_count' => 'nullable|integer|min:1',
            'retention_days' => 'nullable|integer|min:1',
            'is_active' => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $schedule = $this->backupService->createSchedule($site, $request->all());

        return response()->json([
            'message' => 'Backup schedule created successfully',
            'schedule' => $schedule,
        ], 201);
    }

    /**
     * @OA\Put(
     *     path="/api/sites/{site_id}/backup-schedules/{schedule_id}",
     *     tags={"Backups"},
     *     summary="Update a backup schedule",
     *
     *     @OA\Parameter(
     *         name="site_id",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Parameter(
     *         name="schedule_id",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(response=200, description="Schedule updated"),
     *     @OA\Response(response=404, description="Schedule not found")
     * )
     */
    public function updateSchedule(Request $request, string $siteId, string $scheduleId): JsonResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageBackups', $site);
        $schedule = BackupSchedule::where('site_id', $siteId)->findOrFail($scheduleId);

        $validator = Validator::make($request->all(), [
            'name' => 'string|max:255',
            'type' => 'in:full,incremental,database,files',
            'frequency' => 'in:daily,weekly,monthly,custom',
            'is_active' => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $schedule = $this->backupService->updateSchedule($schedule, $request->all());

        return response()->json([
            'message' => 'Backup schedule updated successfully',
            'schedule' => $schedule,
        ]);
    }

    /**
     * @OA\Delete(
     *     path="/api/sites/{site_id}/backup-schedules/{schedule_id}",
     *     tags={"Backups"},
     *     summary="Delete a backup schedule",
     *
     *     @OA\Parameter(
     *         name="site_id",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Parameter(
     *         name="schedule_id",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(response=200, description="Schedule deleted"),
     *     @OA\Response(response=404, description="Schedule not found")
     * )
     */
    public function deleteSchedule(Request $request, string $siteId, string $scheduleId): JsonResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageBackups', $site);
        $schedule = BackupSchedule::where('site_id', $siteId)->findOrFail($scheduleId);

        $deleteBackups = $request->boolean('delete_backups', false);
        $this->backupService->deleteSchedule($schedule, $deleteBackups);

        return response()->json([
            'message' => 'Backup schedule deleted successfully',
        ]);
    }

    // ========================================
    // Storage Locations
    // ========================================

    /**
     * @OA\Get(
     *     path="/api/backup-storage-locations",
     *     tags={"Backups"},
     *     summary="List all storage locations",
     *
     *     @OA\Response(response=200, description="List of storage locations")
     * )
     */
    public function listStorageLocations(): JsonResponse
    {
        $this->authorize('backup.view');
        $locations = BackupStorageLocation::active()->where('user_id', auth()->id())->get();

        return response()->json($locations);
    }

    /**
     * @OA\Post(
     *     path="/api/backup-storage-locations",
     *     tags={"Backups"},
     *     summary="Create a storage location",
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"name", "type", "config"},
     *
     *             @OA\Property(property="name", type="string", example="AWS S3"),
     *             @OA\Property(property="type", type="string", enum={"local", "s3", "ftp", "sftp"}),
     *             @OA\Property(property="config", type="object"),
     *             @OA\Property(property="is_default", type="boolean", example=false),
     *             @OA\Property(property="is_active", type="boolean", example=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=201, description="Storage location created"),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function createStorageLocation(Request $request): JsonResponse
    {
        $this->authorize('backup.configure');
        $request->merge(['user_id' => auth()->id()]);
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'type' => 'required|in:local,s3,ftp,sftp',
            'config' => 'required|array',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $location = $this->backupService->createStorageLocation($request->all());

        return response()->json([
            'message' => 'Storage location created successfully',
            'location' => $location,
        ], 201);
    }

    /**
     * @OA\Post(
     *     path="/api/backup-storage-locations/{location_id}/test",
     *     tags={"Backups"},
     *     summary="Test storage location connection",
     *
     *     @OA\Parameter(
     *         name="location_id",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(response=200, description="Connection test result")
     * )
     */
    public function testStorageConnection(string $locationId): JsonResponse
    {
        $this->authorize('backup.configure');
        $location = BackupStorageLocation::where('user_id', auth()->id())->findOrFail($locationId);

        $success = $this->backupService->testStorageConnection($location);

        return response()->json([
            'success' => $success,
            'message' => $success ? 'Connection successful' : 'Connection failed',
            'test_status' => $location->last_test_status,
            'last_test_at' => $location->last_test_at,
        ]);
    }

    /**
     * @OA\Delete(
     *     path="/api/backup-storage-locations/{location_id}",
     *     tags={"Backups"},
     *     summary="Delete a storage location",
     *
     *     @OA\Parameter(
     *         name="location_id",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid")
     *     ),
     *
     *     @OA\Response(response=200, description="Storage location deleted"),
     *     @OA\Response(response=400, description="Cannot delete default location")
     * )
     */
    public function deleteStorageLocation(string $locationId): JsonResponse
    {
        $this->authorize('backup.configure');
        $location = BackupStorageLocation::where('user_id', auth()->id())->findOrFail($locationId);

        $success = $this->backupService->deleteStorageLocation($location);

        if (! $success) {
            return response()->json([
                'message' => 'Cannot delete default storage location',
            ], 400);
        }

        return response()->json([
            'message' => 'Storage location deleted successfully',
        ]);
    }

    /** Queue a full backup and encrypt it with a password from the panel. */
    public function createEncryptedBackup(Request $request, Site $site): RedirectResponse
    {
        $this->authorize('manageBackups', $site);

        $data = $request->validate([
            'password' => ['required', 'string', 'min:8', 'max:255'],
        ]);

        $backup = $this->backupService->createFullBackup($site, [
            'include_database' => true,
            'include_files' => true,
            'include_email' => false,
            'encrypt' => true,
            'password' => $data['password'],
        ]);

        if ($backup->status === 'failed') {
            return redirect()->back()->with('failed', 'Encrypted backup failed.');
        }

        return redirect()->back()->with('success', 'Encrypted backup queued.');
    }

    /** Decrypt an encrypted backup with a password from the panel, then restore it. */
    public function restoreEncryptedBackup(Request $request, Site $site, Backup $backup): RedirectResponse
    {
        $this->authorize('manageBackups', $site);
        abort_unless($backup->site_id === $site->site_id, 404);

        $data = $request->validate([
            'password' => ['required', 'string', 'min:8', 'max:255'],
            'restore_database' => ['boolean'],
            'restore_files' => ['boolean'],
        ]);

        $restoreDatabase = array_key_exists('restore_database', $data)
            ? (bool) $data['restore_database']
            : true;
        $restoreFiles = array_key_exists('restore_files', $data)
            ? (bool) $data['restore_files']
            : true;

        if (! $restoreDatabase && ! $restoreFiles) {
            return redirect()->back()->with('failed', 'Pick files or the database to restore.');
        }

        $restored = $this->backupService->restoreBackup($backup, [
            'password' => $data['password'],
            'restore_database' => $restoreDatabase,
            'restore_files' => $restoreFiles,
        ]);

        return $restored
            ? redirect()->back()->with('success', 'Encrypted backup restore queued.')
            : redirect()->back()->with('failed', 'Encrypted backup could not be restored.');
    }
}
