<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Server;
use App\Models\Site;
use App\Services\MigrationBackupReader;
use App\Services\MigrationBackupRestoreService;
use App\Services\MigrationImporterService;
use App\Services\MigrationRemotePreviewService;
use App\Services\MigrationResyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use JsonException;

class MigrationImportController extends Controller
{
    /**
     * @var array<int, string>
     */
    private const SOURCES = ['plesk', 'cpanel', 'directadmin'];

    public function __construct(
        protected MigrationImporterService $importer,
        protected MigrationRemotePreviewService $remotePreview,
        protected MigrationBackupReader $backupReader,
        protected MigrationResyncService $resync,
    ) {}

    /**
     * Check migration data without writing anything.
     *
     * @OA\Post(
     *     path="/migrations/preview",
     *     summary="Preview a migration import",
     *     description="Checks Plesk, cPanel or DirectAdmin data and reports counts and conflicts. Nothing is created.",
     *     tags={"Migration"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"source","data"},
     *
     *             @OA\Property(property="source", type="string", enum={"plesk","cpanel","directadmin"}, example="plesk"),
     *             @OA\Property(property="data", type="object", description="Export data with sites, databases, dns and mailboxes")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Migration checked",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="source", type="string", example="plesk"),
     *             @OA\Property(property="dry_run", type="boolean", example=true),
     *             @OA\Property(property="estimated_imports", type="integer", example=2),
     *             @OA\Property(property="domain_conflicts", type="array", @OA\Items(type="string")),
     *             @OA\Property(property="dns_conflicts", type="array", @OA\Items(type="string"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="No site create permission"),
     *     @OA\Response(response=422, description="Invalid source or data")
     * )
     */
    public function preview(Request $request): JsonResponse
    {
        $this->authorize('create', Site::class);

        $validated = $this->validatePayload($request);
        $data = $validated['data'];

        $report = $this->importer->getDryRunReport($data);
        $preflight = $this->importer->preflight($data['preflight'] ?? $data);

        return response()->json(array_merge([
            'success' => true,
            'source' => $validated['source'],
            'preflight' => $preflight,
        ], $report));
    }

    /**
     * Check a migration export uploaded as a JSON file. Nothing is created.
     *
     * @OA\Post(
     *     path="/migrations/preview-file",
     *     summary="Preview an uploaded migration export",
     *     description="Reads a JSON export file and reports counts and conflicts without creating anything.",
     *     tags={"Migration"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\MediaType(
     *             mediaType="multipart/form-data",
     *
     *             @OA\Schema(
     *                 required={"source","file"},
     *
     *                 @OA\Property(property="source", type="string", enum={"plesk","cpanel","directadmin"}, example="plesk"),
     *                 @OA\Property(property="file", type="string", format="binary", description="JSON export, at most 2 MB")
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Migration checked",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="source", type="string", example="plesk"),
     *             @OA\Property(property="dry_run", type="boolean", example=true),
     *             @OA\Property(property="estimated_imports", type="integer", example=2),
     *             @OA\Property(property="domain_conflicts", type="array", @OA\Items(type="string")),
     *             @OA\Property(property="dns_conflicts", type="array", @OA\Items(type="string"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="No site create permission"),
     *     @OA\Response(response=422, description="Invalid source, file or data")
     * )
     */
    public function previewFile(Request $request): JsonResponse
    {
        $this->authorize('create', Site::class);

        $validated = $request->validate([
            'source' => ['required', 'string', 'in:'.implode(',', self::SOURCES)],
            'file' => ['required', 'file', 'max:2048'],
        ]);

        $data = $this->validateExportData($this->decodeExport($validated['file']));

        $report = $this->importer->getDryRunReport($data);
        $preflight = $this->importer->preflight($data['preflight'] ?? $data);

        return response()->json(array_merge([
            'success' => true,
            'source' => $validated['source'],
            'preflight' => $preflight,
        ], $report));
    }

    /**
     * Check a migration export inside an uploaded backup archive. Nothing is created.
     *
     * @OA\Post(
     *     path="/migrations/preview-backup",
     *     summary="Preview a migration backup",
     *     description="Reads a JSON export from a tar.gz backup and reports counts and conflicts. Nothing is created.",
     *     tags={"Migration"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\MediaType(
     *             mediaType="multipart/form-data",
     *
     *             @OA\Schema(
     *                 required={"source","file"},
     *
     *                 @OA\Property(property="source", type="string", enum={"plesk","cpanel","directadmin"}, example="plesk"),
     *                 @OA\Property(property="file", type="string", format="binary", description="tar.gz backup with a JSON export, at most 20 MB")
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Backup checked",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="source", type="string", example="plesk"),
     *             @OA\Property(property="dry_run", type="boolean", example=true),
     *             @OA\Property(property="export_file", type="string", example="migration.json"),
     *             @OA\Property(property="estimated_imports", type="integer", example=2),
     *             @OA\Property(property="domain_conflicts", type="array", @OA\Items(type="string")),
     *             @OA\Property(property="dns_conflicts", type="array", @OA\Items(type="string"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="No site create permission"),
     *     @OA\Response(response=422, description="Invalid source, backup or data")
     * )
     */
    public function previewBackup(Request $request): JsonResponse
    {
        $this->authorize('create', Site::class);

        $validated = $request->validate([
            'source' => ['required', 'string', 'in:'.implode(',', self::SOURCES)],
            'file' => ['required', 'file', 'max:20480'],
        ]);

        $backup = $this->backupReader->read($request->file('file'));
        $data = $this->validateExportData($backup['data']);

        $report = $this->importer->getDryRunReport($data);
        $preflight = $this->importer->preflight($data['preflight'] ?? $data);

        return response()->json(array_merge([
            'success' => true,
            'source' => $validated['source'],
            'preflight' => $preflight,
            'export_file' => $backup['export_file'],
            'other_files' => $backup['other_files'],
        ], $report));
    }

    /**
     * Import sites, databases, DNS records and mailboxes from a backup archive.
     *
     * @OA\Post(
     *     path="/migrations/import-backup",
     *     summary="Import a migration backup",
     *     description="Reads a JSON export from a tar.gz backup and creates sites, databases, DNS records and mailboxes. Conflicts block the import. Use the preview call first.",
     *     tags={"Migration"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\MediaType(
     *             mediaType="multipart/form-data",
     *
     *             @OA\Schema(
     *                 required={"source","file"},
     *
     *                 @OA\Property(property="source", type="string", enum={"plesk","cpanel","directadmin"}, example="plesk"),
     *                 @OA\Property(property="file", type="string", format="binary", description="tar.gz backup with a JSON export, at most 20 MB")
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Import finished",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="source", type="string", example="plesk"),
     *             @OA\Property(property="export_file", type="string", example="migration.json"),
     *             @OA\Property(property="completed", type="boolean", example=true),
     *             @OA\Property(property="success_count", type="integer", example=2),
     *             @OA\Property(property="fail_count", type="integer", example=0),
     *             @OA\Property(property="log", type="array", @OA\Items(type="object"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="No site create permission"),
     *     @OA\Response(response=422, description="Invalid source, backup, data or conflicts")
     * )
     */
    public function importBackup(Request $request): JsonResponse
    {
        $this->authorize('create', Site::class);

        $validated = $request->validate([
            'source' => ['required', 'string', 'in:'.implode(',', self::SOURCES)],
            'file' => ['required', 'file', 'max:20480'],
        ]);

        $backup = $this->backupReader->read($request->file('file'));
        $data = $this->validateExportData($backup['data']);

        $report = $this->importer->getDryRunReport($data);
        if ($report['domain_conflicts'] !== [] || $report['dns_conflicts'] !== []) {
            throw ValidationException::withMessages([
                'file' => 'The backup has conflicts. Run a new preview after you fix them.',
            ]);
        }

        return response()->json(array_merge([
            'success' => true,
            'source' => $validated['source'],
            'export_file' => $backup['export_file'],
            'other_files' => $backup['other_files'],
        ], $this->importer->import($data, $validated['source'])));
    }

    /**
     * Restore site files or a database from an uploaded migration backup.
     *
     * @OA\Post(
     *     path="/migrations/restore-backup",
     *     summary="Restore from a migration backup",
     *     description="Reads files.tar.gz and database.sql.gz from a migration backup and queues a restore on a site on this server or another managed server through the existing backup restore services.",
     *     tags={"Migration"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\MediaType(
     *             mediaType="multipart/form-data",
     *
     *             @OA\Schema(
     *                 required={"confirm","target_site_id","file"},
     *
     *                 @OA\Property(property="confirm", type="boolean", example=true),
     *                 @OA\Property(property="target_site_id", type="string", example="ste_abc123"),
     *                 @OA\Property(property="restore_files", type="boolean", example=true),
     *                 @OA\Property(property="restore_database", type="boolean", example=true),
     *                 @OA\Property(property="file", type="string", format="binary", description="tar.gz migration backup, at most 20 MB")
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=202, description="Restore queued"),
     *     @OA\Response(response=400, description="Backup cannot be restored to that site"),
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="No backup permission"),
     *     @OA\Response(response=422, description="Invalid file, site or selection")
     * )
     */
    public function restoreBackup(Request $request, MigrationBackupRestoreService $restore): JsonResponse
    {
        $data = $request->validate([
            'confirm' => ['required', 'accepted'],
            'target_site_id' => ['required', 'string'],
            'file' => ['required', 'file', 'max:20480'],
            'restore_files' => ['boolean'],
            'restore_database' => ['boolean'],
        ]);

        $restoreFiles = array_key_exists('restore_files', $data) ? (bool) $data['restore_files'] : true;
        $restoreDatabase = array_key_exists('restore_database', $data) ? (bool) $data['restore_database'] : true;

        if (! $restoreFiles && ! $restoreDatabase) {
            return response()->json(['message' => 'Pick files or the database to restore'], 422);
        }

        $target = Site::where('site_id', $data['target_site_id'])->firstOrFail();
        $this->authorize('manageBackups', $target);

        $queued = $restore->restore(
            auth()->user(),
            $request->file('file'),
            $target,
            $restoreFiles,
            $restoreDatabase
        );

        if (! $queued) {
            return response()->json(['message' => 'Migration backup cannot be restored to that site'], 400);
        }

        return response()->json([
            'message' => "Migration backup restore queued for {$target->domain}",
            'target_site_id' => (string) $target->site_id,
            'restore_files' => $restoreFiles,
            'restore_database' => $restoreDatabase,
        ], 202);
    }

    /**
     * Check which databases and mailboxes a resync would change. Nothing is written.
     *
     * @OA\Post(
     *     path="/migrations/resync-preview",
     *     summary="Preview a migration resync",
     *     description="Checks database and mailbox data against existing sites and reports planned changes. Nothing is created or updated.",
     *     tags={"Migration"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"source","data"},
     *
     *             @OA\Property(property="source", type="string", enum={"plesk","cpanel","directadmin"}, example="plesk"),
     *             @OA\Property(property="data", type="object", description="Export data with databases and mailboxes")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Resync checked",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="dry_run", type="boolean", example=true),
     *             @OA\Property(property="estimated_changes", type="integer", example=3),
     *             @OA\Property(property="skipped", type="array", @OA\Items(type="string"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="No site create permission"),
     *     @OA\Response(response=422, description="Invalid source or data")
     * )
     */
    public function previewResync(Request $request): JsonResponse
    {
        $this->authorize('create', Site::class);

        $validated = $this->validatePayload($request);

        return response()->json($this->resync->preview($validated['data']));
    }

    /**
     * Sync databases and mailboxes from export data into existing sites.
     *
     * @OA\Post(
     *     path="/migrations/resync",
     *     summary="Resync migration databases and mailboxes",
     *     description="Creates missing databases and mailboxes and updates existing ones. Sites and DNS records are not changed.",
     *     tags={"Migration"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"source","data"},
     *
     *             @OA\Property(property="source", type="string", enum={"plesk","cpanel","directadmin"}, example="plesk"),
     *             @OA\Property(property="data", type="object", description="Export data with databases and mailboxes")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Resync finished",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="created", type="integer", example=2),
     *             @OA\Property(property="updated", type="integer", example=1),
     *             @OA\Property(property="skipped", type="integer", example=0),
     *             @OA\Property(property="failed", type="integer", example=0),
     *             @OA\Property(property="log", type="array", @OA\Items(type="object"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="No site create permission"),
     *     @OA\Response(response=422, description="Invalid source or data")
     * )
     */
    public function resync(Request $request): JsonResponse
    {
        $this->authorize('create', Site::class);

        $validated = $this->validatePayload($request);

        return response()->json($this->resync->resync($validated['data']));
    }

    /**
     * Check a migration export on a managed server over SFTP. Nothing is created.
     *
     * @OA\Post(
     *     path="/migrations/preview-remote",
     *     summary="Preview a remote migration export",
     *     description="Reads a JSON export from a managed server over SFTP and reports counts and conflicts. Nothing is created.",
     *     tags={"Migration"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"source","server_id","path"},
     *
     *             @OA\Property(property="source", type="string", enum={"plesk","cpanel","directadmin"}, example="plesk"),
     *             @OA\Property(property="server_id", type="integer", example=1),
     *             @OA\Property(property="path", type="string", example="/tmp/export.json")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Migration checked",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="source", type="string", example="plesk"),
     *             @OA\Property(property="dry_run", type="boolean", example=true),
     *             @OA\Property(property="estimated_imports", type="integer", example=2),
     *             @OA\Property(property="domain_conflicts", type="array", @OA\Items(type="string")),
     *             @OA\Property(property="dns_conflicts", type="array", @OA\Items(type="string"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="No site create permission"),
     *     @OA\Response(response=422, description="Invalid source, server, path or data")
     * )
     */
    public function previewRemote(Request $request): JsonResponse
    {
        $this->authorize('create', Site::class);

        $validated = $request->validate([
            'source' => ['required', 'string', 'in:'.implode(',', self::SOURCES)],
            'server_id' => ['required', 'integer', 'exists:servers,id'],
            'path' => ['required', 'string', 'max:255'],
        ]);

        /** @var Server $server */
        $server = Server::findOrFail($validated['server_id']);
        $report = $this->remotePreview->preview($server, $validated['path'], $validated['source']);

        return response()->json($report);
    }

    /**
     * Import an export that lives on a managed server over SFTP.
     *
     * @OA\Post(
     *     path="/migrations/import-remote",
     *     summary="Import a remote migration export",
     *     description="Reads a JSON export from a managed server over SFTP and creates sites, databases, DNS records and mailboxes. Conflicts block the import. Use the preview call first.",
     *     tags={"Migration"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"source","server_id","path"},
     *
     *             @OA\Property(property="source", type="string", enum={"plesk","cpanel","directadmin"}, example="plesk"),
     *             @OA\Property(property="server_id", type="integer", example=1),
     *             @OA\Property(property="path", type="string", example="/tmp/export.json")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Import finished",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="source", type="string", example="plesk"),
     *             @OA\Property(property="path", type="string", example="/tmp/export.json"),
     *             @OA\Property(property="completed", type="boolean", example=true),
     *             @OA\Property(property="success_count", type="integer", example=2),
     *             @OA\Property(property="fail_count", type="integer", example=0),
     *             @OA\Property(property="log", type="array", @OA\Items(type="object"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="No site create permission"),
     *     @OA\Response(response=422, description="Invalid source, server, path, data or conflicts")
     * )
     */
    public function importRemote(Request $request): JsonResponse
    {
        $this->authorize('create', Site::class);

        $validated = $request->validate([
            'source' => ['required', 'string', 'in:'.implode(',', self::SOURCES)],
            'server_id' => ['required', 'integer', 'exists:servers,id'],
            'path' => ['required', 'string', 'max:255'],
        ]);

        /** @var Server $server */
        $server = Server::findOrFail($validated['server_id']);

        return response()->json(
            $this->remotePreview->import($server, $validated['path'], $validated['source'])
        );
    }

    /**
     * Import sites, databases, DNS records and mailboxes from an export.
     *
     * @OA\Post(
     *     path="/migrations/import",
     *     summary="Import migration data",
     *     description="Creates sites, databases, DNS records and mailboxes from checked export data. Existing domains are skipped. Use the preview call first.",
     *     tags={"Migration"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"source","data"},
     *
     *             @OA\Property(property="source", type="string", enum={"plesk","cpanel","directadmin"}, example="plesk"),
     *             @OA\Property(property="data", type="object", description="Export data with sites, databases, dns and mailboxes")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Import finished",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="source", type="string", example="plesk"),
     *             @OA\Property(property="completed", type="boolean", example=true),
     *             @OA\Property(property="success_count", type="integer", example=2),
     *             @OA\Property(property="fail_count", type="integer", example=0),
     *             @OA\Property(property="log", type="array", @OA\Items(type="object"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="No site create permission"),
     *     @OA\Response(response=422, description="Invalid source or data")
     * )
     */
    public function import(Request $request): JsonResponse
    {
        $this->authorize('create', Site::class);

        $validated = $this->validatePayload($request);
        $result = $this->importer->import($validated['data'], $validated['source']);

        return response()->json(array_merge([
            'success' => true,
            'source' => $validated['source'],
        ], $result));
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeExport(UploadedFile $file): array
    {
        $contents = file_get_contents($file->getRealPath());

        if ($contents === false) {
            throw ValidationException::withMessages(['file' => 'The export file could not be read.']);
        }

        try {
            $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages(['file' => 'The export file must contain valid JSON.']);
        }

        if (! is_array($decoded)) {
            throw ValidationException::withMessages(['file' => 'The export file must contain a JSON object.']);
        }

        return $decoded;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validateExportData(array $data): array
    {
        $rules = Arr::except($this->payloadRules(), ['source']);

        return Validator::make(['data' => $data], $rules)->validate()['data'];
    }

    /**
     * @return array{source: string, data: array<string, mixed>}
     */
    private function validatePayload(Request $request): array
    {
        return $request->validate($this->payloadRules());
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function payloadRules(): array
    {
        return [
            'source' => ['required', 'string', 'in:'.implode(',', self::SOURCES)],
            'data' => ['required', 'array'],
            'data.preflight' => ['sometimes', 'array'],
            'data.sites' => ['sometimes', 'array', 'max:100'],
            'data.sites.*' => ['array'],
            'data.sites.*.domain' => ['required', 'string', 'max:255'],
            'data.sites.*.username' => ['sometimes', 'string', 'max:64'],
            'data.sites.*.password' => ['sometimes', 'string', 'max:255'],
            'data.sites.*.db_password' => ['sometimes', 'string', 'max:255'],
            'data.sites.*.php' => ['sometimes', 'string', 'max:16'],
            'data.sites.*.basepath' => ['sometimes', 'string', 'max:255'],
            'data.sites.*.aliases' => ['sometimes', 'array', 'max:50'],
            'data.sites.*.aliases.*' => ['string', 'max:255'],
            'data.databases' => ['sometimes', 'array', 'max:100'],
            'data.databases.*' => ['array'],
            'data.databases.*.name' => ['required', 'string', 'max:64'],
            'data.databases.*.site_domain' => ['sometimes', 'string', 'max:255'],
            'data.databases.*.users' => ['sometimes', 'array', 'max:50'],
            'data.databases.*.users.*.username' => ['required', 'string', 'max:64'],
            'data.databases.*.users.*.password' => ['sometimes', 'string', 'max:255'],
            'data.dns' => ['sometimes', 'array', 'max:500'],
            'data.dns.*' => ['array'],
            'data.dns.*.zone' => ['required', 'string', 'max:255'],
            'data.dns.*.value' => ['required', 'string', 'max:4096'],
            'data.dns.*.domain' => ['sometimes', 'string', 'max:255'],
            'data.dns.*.domain_id' => ['sometimes', 'string', 'max:64'],
            'data.dns.*.site_id' => ['sometimes', 'string', 'max:64'],
            'data.dns.*.type' => ['sometimes', 'string', 'max:32'],
            'data.dns.*.ttl' => ['sometimes', 'integer', 'min:0', 'max:2147483647'],
            'data.dns.*.priority' => ['sometimes', 'nullable', 'integer'],
            'data.mailboxes' => ['sometimes', 'array', 'max:200'],
            'data.mailboxes.*' => ['array'],
            'data.mailboxes.*.email' => ['required', 'email', 'max:255'],
            'data.mailboxes.*.domain' => ['sometimes', 'string', 'max:255'],
            'data.mailboxes.*.password' => ['sometimes', 'string', 'max:255'],
            'data.mailboxes.*.quota_mb' => ['sometimes', 'integer', 'min:1', 'max:1048576'],
            'data.mailboxes.*.active' => ['sometimes', 'boolean'],
            'data.mailboxes.*.forwarders' => ['sometimes', 'array', 'max:50'],
            'data.mailboxes.*.forwarders.*.destination' => ['required', 'email', 'max:255'],
            'data.mailboxes.*.forwarders.*.source' => ['sometimes', 'email', 'max:255'],
        ];
    }
}
