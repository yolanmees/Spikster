<?php

use App\Http\Controllers\DatabaseController;
use App\Http\Controllers\DnsRecordsController;
use App\Http\Controllers\Site\CredentialController;
use App\Http\Controllers\Site\WordPressController;
use App\Models\Site;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])->group(function () {

    Route::get('/sites', function () {
        return view('site.list');
    })->name('site.list');

    Route::get('/sites/create', function () {
        return view('site.create');
    })->name('site.create');

    Route::get('/sites/{site_id}', function ($site_id) {
        return redirect()->route('site.edit.section', ['site_id' => $site_id, 'section' => 'overview']);
    })->name('site.edit');

    Route::get('/sites/{site_id}/manage/{section}', function ($site_id, $section) {
        $allowedSections = ['overview', 'configuration', 'security', 'integrations', 'deployments', 'services', 'tools'];

        abort_unless(in_array($section, $allowedSections, true), 404);

        $site = Site::where('site_id', $site_id)->firstOrFail();

        return view('site.edit', compact('site_id', 'section', 'site'));
    })->name('site.edit.section');

    // database
    Route::get('/site/{site_id}/database', [DatabaseController::class, 'index'])->name('site.database');
    Route::post('/site/{site_id}/database/create/database', [DatabaseController::class, 'createDatabase'])->name('site.database.create.database');
    Route::post('/site/{site_id}/database/create/user', [DatabaseController::class, 'createUser'])->name('site.database.create.user');
    Route::post('/site/{site_id}/database/create/link', [DatabaseController::class, 'linkDatabaseUser'])->name('site.database.create.link');
    Route::post('/site/{site_id}/database/link/privileges', [DatabaseController::class, 'updatePrivileges'])->name('site.database.link.privileges');
    Route::post('/site/{site_id}/database/export', [DatabaseController::class, 'exportDatabase'])->name('site.database.export');
    Route::post('/site/{site_id}/database/import/preview', [DatabaseController::class, 'previewImport'])->name('site.database.import.preview');
    Route::post('/site/{site_id}/database/import', [DatabaseController::class, 'importDatabase'])->name('site.database.import');
    Route::post('/site/{site_id}/database/clone', [DatabaseController::class, 'cloneDatabase'])->name('site.database.clone');
    Route::post('/site/{site_id}/database/rename', [DatabaseController::class, 'renameDatabase'])->name('site.database.rename');
    Route::post('/site/{site_id}/database/maintenance', [DatabaseController::class, 'maintainDatabase'])->name('site.database.maintenance');
    Route::delete('/site/{site_id}/database/delete/database', [DatabaseController::class, 'deleteDatabase'])->name('site.database.delete.database');
    Route::delete('/site/{site_id}/database/delete/user', [DatabaseController::class, 'deleteUser'])->name('site.database.delete.user');
    Route::delete('/site/{site_id}/database/delete/link', [DatabaseController::class, 'deleteLink'])->name('site.database.delete.link');

    // wordpress
    Route::get('/site/{site_id}/wordpress', [WordPressController::class, 'index'])->name('site.wordpress');
    Route::post('/site/{site_id}/wordpress/create', [WordPressController::class, 'create'])->name('site.wordpress.create');
    Route::delete('/site/{site_id}/wordpress/delete', [WordPressController::class, 'delete'])->name('site.wordpress.delete');

    // dns (redirects to new domain management)
    Route::get('/site/{site_id}/dns', [DnsRecordsController::class, 'index'])->name('site.dns');
    Route::get('/site/{site_id}/dns/new', [DnsRecordsController::class, 'index'])->name('site.dns.new');
    Route::post('/site/{site_id}/dns/create', [DnsRecordsController::class, 'index'])->name('site.dns.create');
    Route::get('/site/{site_id}/dns/{dns_id}', [DnsRecordsController::class, 'index'])->name('site.dns.edit');
    Route::put('/site/{site_id}/dns/{dns_id}', [DnsRecordsController::class, 'index'])->name('site.dns.update');
    Route::delete('/site/{site_id}/dns/{dns_id}/delete', [DnsRecordsController::class, 'index'])->name('site.dns.delete');

    // pdf after creation
    Route::get('/pdf/{site_id}/{token}', [CredentialController::class, 'pdf']);
});
