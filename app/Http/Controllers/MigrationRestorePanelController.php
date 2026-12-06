<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Services\MigrationBackupRestoreService;
use App\Services\MigrationPanelRestoreService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class MigrationRestorePanelController extends Controller
{
    public function show(): View
    {
        $this->authorize('create', Site::class);

        return view('migration.restore');
    }

    public function preview(
        Request $request,
        MigrationPanelRestoreService $service,
        MigrationBackupRestoreService $restore,
    ): View {
        $this->authorize('create', Site::class);

        $validated = $request->validate([
            'file' => ['required', 'file', 'max:20480'],
        ]);

        $preview = $service->preview($request->file('file'));
        $targets = Site::query()
            ->where('panel', false)
            ->with('server')
            ->orderBy('domain')
            ->get()
            ->filter(fn (Site $site) => Gate::forUser($request->user())->allows('manageBackups', $site)
                && $restore->sourceFor($request->user(), $site) instanceof Site)
            ->values();

        return view('migration.restore-preview', ['preview' => $preview, 'targets' => $targets]);
    }

    public function restore(Request $request, MigrationPanelRestoreService $service): RedirectResponse
    {
        $this->authorize('create', Site::class);

        $validated = $request->validate([
            'token' => ['required', 'string', 'size:32'],
            'target_site_id' => ['required', 'string'],
            'confirm' => ['required', 'accepted'],
            'restore_files' => ['sometimes', 'boolean'],
            'restore_database' => ['sometimes', 'boolean'],
        ]);

        $target = Site::where('site_id', $validated['target_site_id'])->firstOrFail();
        $this->authorize('manageBackups', $target);

        $result = $service->restore(
            $validated['token'],
            $target,
            (bool) ($validated['restore_files'] ?? false),
            (bool) ($validated['restore_database'] ?? false),
        );

        return redirect()->route('migration.restore.show')
            ->with($result['success'] ? 'success' : 'error', (string) $result['message']);
    }
}
