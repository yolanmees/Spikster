<?php

namespace App\Http\Controllers;

use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\DatabaseUserLink;
use App\Models\ExternalDatabaseServer;
use App\Models\Site;
use App\Services\DatabaseCloneService;
use App\Services\DatabaseExportService;
use App\Services\DatabaseImportService;
use App\Services\DatabaseInfoService;
use App\Services\DatabaseMaintenanceService;
use App\Services\DatabaseRenameService;
use App\Services\DatabaseService;
use App\Services\DatabaseUserPrivilegeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class DatabaseController extends Controller
{
    protected DatabaseService $databaseService;

    protected DatabaseExportService $databaseExportService;

    protected DatabaseCloneService $databaseCloneService;

    protected DatabaseImportService $databaseImportService;

    protected DatabaseInfoService $databaseInfoService;

    protected DatabaseMaintenanceService $databaseMaintenanceService;

    protected DatabaseRenameService $databaseRenameService;

    protected DatabaseUserPrivilegeService $databaseUserPrivilegeService;

    public function __construct(
        DatabaseService $databaseService,
        DatabaseExportService $databaseExportService,
        DatabaseImportService $databaseImportService,
        DatabaseInfoService $databaseInfoService,
        DatabaseMaintenanceService $databaseMaintenanceService,
        DatabaseCloneService $databaseCloneService,
        DatabaseRenameService $databaseRenameService,
        DatabaseUserPrivilegeService $databaseUserPrivilegeService
    ) {
        $this->databaseService = $databaseService;
        $this->databaseExportService = $databaseExportService;
        $this->databaseCloneService = $databaseCloneService;
        $this->databaseImportService = $databaseImportService;
        $this->databaseInfoService = $databaseInfoService;
        $this->databaseMaintenanceService = $databaseMaintenanceService;
        $this->databaseRenameService = $databaseRenameService;
        $this->databaseUserPrivilegeService = $databaseUserPrivilegeService;
    }

    public function index(string $siteId): View
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageDatabases', $site);
        $databases = Database::with('users')->where('site_id', $siteId)->get();
        $databaseUsers = DatabaseUser::where('site_id', $siteId)->get();
        $links = DatabaseUserLink::with(['databaseUser', 'database'])
            ->whereHas('database', fn ($query) => $query->where('site_id', $siteId))
            ->whereHas('databaseUser', fn ($query) => $query->where('site_id', $siteId))
            ->get();
        $databaseInfo = $this->databaseInfoService->detailsFor($databases);
        $externalServers = ExternalDatabaseServer::where('user_id', Auth::id())->orderBy('name')->get();

        $maintenance = [];
        foreach ($databases as $database) {
            $name = (string) $database->database_name;
            $maintenance[$name] = [
                'tables' => $this->databaseMaintenanceService->tables($name),
                'slow' => $this->databaseMaintenanceService->slowQueries($name),
            ];
        }

        return view('site.database.index', compact('databases', 'databaseUsers', 'links', 'databaseInfo', 'maintenance', 'siteId', 'site', 'externalServers'));
    }

    public function createDatabase(Request $request, string $siteId): RedirectResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageDatabases', $site);
        $request->validate([
            'database_name' => ['required', 'string', 'max:64', 'regex:/^[a-zA-Z][a-zA-Z0-9_]{1,63}$/'],
            'external_server_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        $response = $this->databaseService->createDatabase(
            $request->input('database_name'),
            $siteId,
            $request->integer('external_server_id') ?: null
        );

        return $response['success']
            ? redirect()->back()->with('success', $response['message'])
            : redirect()->back()->with('failed', $response['message']);
    }

    public function createUser(Request $request, string $siteId): RedirectResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageDatabases', $site);
        $request->validate([
            'username' => ['required', 'string', 'max:64', 'regex:/^[a-zA-Z][a-zA-Z0-9_]{1,63}$/'],
            'password' => ['required', 'string', 'min:8'],
            'external_server_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        $response = $this->databaseService->createUser(
            $request->input('username'),
            $request->input('password'),
            $siteId,
            $request->integer('external_server_id') ?: null
        );

        return $response['success']
            ? redirect()->back()->with('success', $response['message'])
            : redirect()->back()->with('failed', $response['message']);
    }

    public function linkDatabaseUser(Request $request, string $siteId): RedirectResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageDatabases', $site);
        $request->validate([
            'username' => ['required', 'integer'],
            'database' => ['required', 'integer'],
            'privileges' => ['sometimes', 'string', 'in:all,admin,read,write'],
        ]);

        $response = $this->databaseService->linkDatabaseUser(
            $request->input('username'),
            $request->input('database'),
            $siteId,
            (string) $request->input('privileges', 'all')
        );

        return $response['success']
            ? redirect()->back()->with('success', $response['message'])
            : redirect()->back()->with('failed', $response['message']);
    }

    public function exportDatabase(Request $request, string $siteId): Response|RedirectResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageDatabases', $site);
        $request->validate(['database_id' => ['required', 'integer']]);

        $database = Database::where('id', $request->input('database_id'))
            ->where('site_id', $siteId)
            ->firstOrFail();

        $result = $this->databaseExportService->dump($database);

        if (! $result['success']) {
            return redirect()->back()->with('failed', $result['message']);
        }

        return response($result['sql'], 200, [
            'Content-Type' => 'application/sql',
            'Content-Disposition' => 'attachment; filename="'.$result['filename'].'"',
        ]);
    }

    public function previewImport(Request $request, string $siteId): \Illuminate\Contracts\View\View|RedirectResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageDatabases', $site);
        $request->validate([
            'database_id' => ['required', 'integer'],
            'sql_file' => ['required', 'file', 'max:2048'],
        ]);

        $database = Database::where('id', $request->input('database_id'))
            ->where('site_id', $siteId)
            ->firstOrFail();

        $preview = $this->databaseImportService->preview($database, $request->file('sql_file'));

        if (! $preview['success']) {
            return redirect()->back()->with('failed', $preview['message']);
        }

        return view('site.database.import-preview', [
            'preview' => $preview,
            'database' => $database,
            'siteId' => $siteId,
        ]);
    }

    public function importDatabase(Request $request, string $siteId): RedirectResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageDatabases', $site);
        $request->validate([
            'database_id' => ['required', 'integer'],
            'token' => ['required', 'string', 'size:32'],
        ]);

        $database = Database::where('id', $request->input('database_id'))
            ->where('site_id', $siteId)
            ->firstOrFail();

        $result = $this->databaseImportService->import($database, (string) $request->input('token'));

        return redirect()->route('site.database', $siteId)
            ->with($result['success'] ? 'success' : 'failed', $result['message']);
    }

    public function cloneDatabase(Request $request, string $siteId): RedirectResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageDatabases', $site);
        $request->validate([
            'database_id' => ['required', 'integer'],
            'database_name' => ['required', 'string', 'max:64', 'regex:/^[a-zA-Z][a-zA-Z0-9_]{1,63}$/'],
        ]);

        $source = Database::where('id', $request->input('database_id'))
            ->where('site_id', $siteId)
            ->firstOrFail();

        $result = $this->databaseCloneService->clone($source, (string) $request->input('database_name'));

        return redirect()->route('site.database', $siteId)
            ->with($result['success'] ? 'success' : 'failed', $result['message']);
    }

    public function renameDatabase(Request $request, string $siteId): RedirectResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageDatabases', $site);
        $request->validate([
            'database_id' => ['required', 'integer'],
            'database_name' => ['required', 'string', 'max:64', 'regex:/^[a-zA-Z][a-zA-Z0-9_]{1,63}$/'],
        ]);

        $database = Database::where('id', $request->input('database_id'))
            ->where('site_id', $siteId)
            ->firstOrFail();

        $result = $this->databaseRenameService->rename($database, (string) $request->input('database_name'));

        return redirect()->route('site.database', $siteId)
            ->with($result['success'] ? 'success' : 'failed', $result['message']);
    }

    public function maintainDatabase(Request $request, string $siteId): RedirectResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageDatabases', $site);
        $request->validate([
            'database_id' => ['required', 'integer'],
            'table' => ['required', 'string', 'max:64', 'regex:/^[a-zA-Z][a-zA-Z0-9_]{0,63}$/'],
            'operation' => ['required', 'string', 'in:check,optimize,repair'],
        ]);

        $database = Database::where('id', $request->input('database_id'))
            ->where('site_id', $siteId)
            ->firstOrFail();

        $result = $this->databaseMaintenanceService->run(
            $database,
            (string) $request->input('table'),
            (string) $request->input('operation')
        );

        return redirect()->route('site.database', $siteId)
            ->with($result['success'] ? 'success' : 'failed', $result['message']);
    }

    public function deleteDatabase(Request $request, string $siteId): RedirectResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageDatabases', $site);
        $request->validate(['database_id' => ['required', 'integer']]);

        $response = $this->databaseService->deleteDatabase($request->input('database_id'), $siteId);

        return $response['success']
            ? redirect()->back()->with('success', $response['message'])
            : redirect()->back()->with('failed', $response['message']);
    }

    public function deleteUser(Request $request, string $siteId): RedirectResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageDatabases', $site);
        $request->validate(['user_id' => ['required', 'integer']]);

        $response = $this->databaseService->deleteUser($request->input('user_id'), $siteId);

        return $response['success']
            ? redirect()->back()->with('success', $response['message'])
            : redirect()->back()->with('failed', $response['message']);
    }

    public function updatePrivileges(Request $request, string $siteId): RedirectResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageDatabases', $site);
        $request->validate([
            'link_id' => ['required', 'integer'],
            'privileges' => ['required', 'string', 'in:all,admin,read,write'],
        ]);

        $link = DatabaseUserLink::with(['databaseUser', 'database'])->findOrFail((int) $request->input('link_id'));

        if (
            (string) ($link->database?->site_id) !== (string) $siteId
            || (string) ($link->databaseUser?->site_id) !== (string) $siteId
        ) {
            abort(404);
        }

        $result = $this->databaseUserPrivilegeService->set($link, (string) $request->input('privileges'));

        return redirect()->back()->with($result['success'] ? 'success' : 'failed', $result['message']);
    }

    public function deleteLink(Request $request, string $siteId): RedirectResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageDatabases', $site);
        $request->validate(['link_id' => ['required', 'integer']]);

        $response = $this->databaseService->unlinkDatabaseUser($request->input('link_id'), $siteId);

        return $response['success']
            ? redirect()->back()->with('success', $response['message'])
            : redirect()->back()->with('failed', $response['message']);
    }
}
