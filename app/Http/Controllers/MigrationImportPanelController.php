<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Services\MigrationPanelImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MigrationImportPanelController extends Controller
{
    public function show(): View
    {
        $this->authorize('create', Site::class);

        return view('migration.import');
    }

    public function preview(Request $request, MigrationPanelImportService $service): View
    {
        $this->authorize('create', Site::class);

        $validated = $request->validate([
            'source' => ['required', 'string', 'in:plesk,cpanel,directadmin'],
            'file' => ['required', 'file', 'max:20480'],
        ]);

        $preview = $service->preview($validated['source'], $request->file('file'));

        return view('migration.preview', ['preview' => $preview]);
    }

    public function import(Request $request, MigrationPanelImportService $service): RedirectResponse
    {
        $this->authorize('create', Site::class);

        $validated = $request->validate([
            'token' => ['required', 'string', 'size:32'],
        ]);

        $result = $service->import($validated['token']);

        return redirect()->route('migration.import.show')
            ->with($result['success'] ? 'success' : 'error', $this->message($result));
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function message(array $result): string
    {
        if (! $result['success']) {
            return (string) $result['message'];
        }

        return 'Migration done. Imported '.$result['success_count'].' items from '.$result['filename']
            .'. Failed: '.$result['fail_count'].'.';
    }
}
