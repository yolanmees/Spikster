<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Services\MigrationPanelResyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MigrationResyncPanelController extends Controller
{
    public function show(): View
    {
        $this->authorize('create', Site::class);

        return view('migration.resync');
    }

    public function preview(Request $request, MigrationPanelResyncService $service): View
    {
        $this->authorize('create', Site::class);

        $validated = $request->validate([
            'source' => ['required', 'string', 'in:plesk,cpanel,directadmin'],
            'file' => ['required', 'file', 'max:20480'],
        ]);

        $preview = $service->preview($validated['source'], $request->file('file'));

        return view('migration.resync-preview', ['preview' => $preview]);
    }

    public function resync(Request $request, MigrationPanelResyncService $service): RedirectResponse
    {
        $this->authorize('create', Site::class);

        $validated = $request->validate([
            'token' => ['required', 'string', 'size:32'],
        ]);

        $result = $service->resync($validated['token']);

        return redirect()->route('migration.resync.show')
            ->with($result['success'] ? 'success' : 'error', $this->message($result));
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function message(array $result): string
    {
        if (! $result['success']) {
            return (string) ($result['message'] ?? 'Resync stopped. Some items failed. Check the export and try again.');
        }

        return 'Resync done. Created '.$result['created'].' and updated '.$result['updated']
            .' records from '.$result['filename'].'. Failed: '.$result['failed'].'.';
    }
}
