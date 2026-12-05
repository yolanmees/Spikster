<?php

namespace App\Http\Controllers;

use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\Site;
use App\Services\DatabaseExportService;
use App\Services\DatabaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DatabaseController extends Controller
{
    protected DatabaseService $databaseService;

    protected DatabaseExportService $databaseExportService;

    public function __construct(DatabaseService $databaseService, DatabaseExportService $databaseExportService)
    {
        $this->databaseService = $databaseService;
        $this->databaseExportService = $databaseExportService;
    }

    public function index($siteId): View
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageDatabases', $site);
        $databases = Database::with('users')->where('site_id', $siteId)->get();
        $databaseUsers = DatabaseUser::where('site_id', $siteId)->get();

        return view('site.database.index', compact('databases', 'databaseUsers', 'siteId'));
    }

    public function createDatabase(Request $request, $siteId): RedirectResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageDatabases', $site);
        $request->validate([
            'database_name' => ['required', 'string', 'max:64', 'regex:/^[a-zA-Z][a-zA-Z0-9_]{1,63}$/'],
        ]);

        $response = $this->databaseService->createDatabase($request->input('database_name'), $siteId);

        return $response['success']
            ? redirect()->back()->with('success', $response['message'])
            : redirect()->back()->with('failed', $response['message']);
    }

    public function createUser(Request $request, $siteId): RedirectResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageDatabases', $site);
        $request->validate([
            'username' => ['required', 'string', 'max:64', 'regex:/^[a-zA-Z][a-zA-Z0-9_]{1,63}$/'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        $response = $this->databaseService->createUser(
            $request->input('username'),
            $request->input('password'),
            $siteId
        );

        return $response['success']
            ? redirect()->back()->with('success', $response['message'])
            : redirect()->back()->with('failed', $response['message']);
    }

    public function linkDatabaseUser(Request $request, $siteId): RedirectResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageDatabases', $site);
        $request->validate([
            'username' => ['required', 'integer'],
            'database' => ['required', 'integer'],
        ]);

        $response = $this->databaseService->linkDatabaseUser(
            $request->input('username'),
            $request->input('database'),
            $siteId
        );

        return $response['success']
            ? redirect()->back()->with('success', $response['message'])
            : redirect()->back()->with('failed', $response['message']);
    }

    public function exportDatabase(Request $request, $siteId)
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

    public function deleteDatabase(Request $request, $siteId): RedirectResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageDatabases', $site);
        $request->validate(['database_id' => ['required', 'integer']]);

        $response = $this->databaseService->deleteDatabase($request->input('database_id'), $siteId);

        return $response['success']
            ? redirect()->back()->with('success', $response['message'])
            : redirect()->back()->with('failed', $response['message']);
    }

    public function deleteUser(Request $request, $siteId): RedirectResponse
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();
        $this->authorize('manageDatabases', $site);
        $request->validate(['user_id' => ['required', 'integer']]);

        $response = $this->databaseService->deleteUser($request->input('user_id'), $siteId);

        return $response['success']
            ? redirect()->back()->with('success', $response['message'])
            : redirect()->back()->with('failed', $response['message']);
    }

    public function deleteLink(Request $request, $siteId): RedirectResponse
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
