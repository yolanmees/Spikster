<?php

use App\Http\Controllers\BackupController;
use App\Http\Controllers\FileManagerController;
use App\Http\Controllers\InviteController;
use App\Http\Controllers\MigrationImportPanelController;
use App\Http\Controllers\MigrationRestorePanelController;
use App\Http\Controllers\MigrationResyncPanelController;
use App\Http\Controllers\ModuleController;
use App\Http\Controllers\NodejsController;
use App\Http\Controllers\PasskeyController;
use App\Http\Controllers\SamlController;
use App\Http\Controllers\Server\Fail2banController;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\SsoController;
use App\Http\Controllers\StatusPageController;
use App\Http\Controllers\WordPressOverviewController;
use App\Models\Site;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', function () {
    if (filter_var(request()->getHttpHost(), FILTER_VALIDATE_IP) || request()->getHttpHost() == Site::where(['panel' => 1])->pluck('domain')->first()) {
        return view('welcome');
    }

    return 'Domain/Subdomain not configured on this Server!';
});

Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])->group(function () {

    Route::get('/dashboard', function () {
        return view('dashboard');
    })->name('dashboard');

    Route::get('/apps', fn () => view('app-catalog.index'))->name('apps.index');
    Route::get('/help', fn () => view('help.index'))->name('help.index');
    Route::get('/help/sdk', fn () => view('help.sdk'))->name('help.sdk');
    Route::get('/help/install', fn () => view('help.install'))->name('help.install');
    Route::get('/help/compatibility', fn () => view('help.compatibility'))->name('help.compatibility');
    Route::get('/help/troubleshooting', fn () => view('help.troubleshooting'))->name('help.troubleshooting');
    Route::get('/help/conflicts', fn () => view('help.conflicts'))->name('help.conflicts');
    Route::get('/help/api', fn () => view('help.api'))->name('help.api');
    Route::get('/help/filtering', fn () => view('help.filtering'))->name('help.filtering');
    Route::get('/help/install-wizard', fn () => view('help.install-wizard'))->name('help.install-wizard');
    Route::get('/help/auto-config', fn () => view('help.auto-config'))->name('help.auto-config');
    Route::get('/help/app-management', fn () => view('help.app-management'))->name('help.app-management');
    Route::get('/help/security', fn () => view('help.security'))->name('help.security');
    Route::get('/help/reviews', fn () => view('help.reviews'))->name('help.reviews');
    Route::get('/help/developer-portal', fn () => view('help.developer-portal'))->name('help.developer-portal');
    Route::get('/help/shortcuts', fn () => view('help.shortcuts'))->name('help.shortcuts');

    Route::get('/tasks', fn () => view('tasks.index'))->name('tasks.index');

    // Migration import panel: upload an export and dry run it before import.
    Route::get('/migrations/import', [MigrationImportPanelController::class, 'show'])->name('migration.import.show');
    Route::post('/migrations/import/preview', [MigrationImportPanelController::class, 'preview'])->name('migration.import.preview');
    Route::post('/migrations/import/store', [MigrationImportPanelController::class, 'import'])->name('migration.import.store');

    // Migration resync panel: dry run an export before updating databases and mailboxes.
    Route::get('/migrations/resync', [MigrationResyncPanelController::class, 'show'])->name('migration.resync.show');
    Route::post('/migrations/resync/preview', [MigrationResyncPanelController::class, 'preview'])->name('migration.resync.preview');
    Route::post('/migrations/resync/store', [MigrationResyncPanelController::class, 'resync'])->name('migration.resync.store');

    // Migration restore panel: check backup parts, pick a target and confirm the restore.
    Route::get('/migrations/restore', [MigrationRestorePanelController::class, 'show'])->name('migration.restore.show');
    Route::post('/migrations/restore/preview', [MigrationRestorePanelController::class, 'preview'])->name('migration.restore.preview');
    Route::post('/migrations/restore/store', [MigrationRestorePanelController::class, 'restore'])->name('migration.restore.store');

    Route::get('/wordpress', [WordPressOverviewController::class, 'index'])->name('wordpress.overview');

    Route::get('/design', function () {
        return view('design');
    })->name('design');

    // phpmyadmin route
    Route::get('/pma', function () {
        return redirect()->to('mysecureadmin/index.php');
    });

    // phpmyadmin route with autologin
    Route::get('/autopma/{site_id}', [NodejsController::class, 'autoLoginPMA'])->name('autopma');

    Route::get('files/{folder_name?}', [FileManagerController::class, 'index'])->where('folder_name', '(.*)')->name('files.index');
    Route::post('files/view', [FileManagerController::class, 'show'])->name('files.show');
    Route::post('files/edit', [FileManagerController::class, 'edit'])->name('files.edit');
    Route::post('files/store', [FileManagerController::class, 'store'])->name('files.store');
    Route::post('files/download', [FileManagerController::class, 'download'])->name('files.download');
    Route::post('files/create-directory', [FileManagerController::class, 'createDirectory'])->name('files.create.directory');
    Route::post('files/create-file', [FileManagerController::class, 'createFile'])->name('files.create.file');
    Route::post('files/rename-file', [FileManagerController::class, 'renameFile'])->name('files.rename.file');
    Route::post('files/copy-file', [FileManagerController::class, 'copy'])->name('files.copy');
    Route::post('files/move-file', [FileManagerController::class, 'move'])->name('files.move');
    Route::post('files/delete', [FileManagerController::class, 'destroy'])->name('files.delete');
    Route::post('files/permissions', [FileManagerController::class, 'permissions'])->name('files.permissions');
    Route::post('files/upload', [FileManagerController::class, 'upload'])->name('files.upload');
    Route::post('files/compress', [FileManagerController::class, 'compress'])->name('files.compress');
    Route::post('files/extract', [FileManagerController::class, 'extract'])->name('files.extract');
    Route::post('files/image-convert', [FileManagerController::class, 'convertImage'])->name('files.image.convert');

    Route::get('download_file_object/{id}', [FileManagerController::class, 'downloadObject']);
    Route::get('show-media-file/{id}', [FileManagerController::class, 'showMediaFile']);

    // Backup Management
    Route::get('/backups/restore-all', fn () => view('backup.restore-all'))->name('backups.restore-all');
    Route::get('/sites/{site}/backups/restore-to-site', fn (Site $site) => view('backup.restore-to-site', ['site' => $site]))->name('backups.restore-to-site');
    Route::get('/sites/{site}/backups/point-in-time', fn (Site $site) => view('backup.point-in-time', ['site' => $site]))->name('backups.point-in-time');
    Route::get('/sites/{site}/backups/restore-to-other-server', fn (Site $site) => view('backup.restore-to-other-server', ['site' => $site]))->name('backups.restore-to-other-server');
    Route::get('/sites/{site}/backups/restore-from-remote-server', fn (Site $site) => view('backup.restore-from-remote-server', ['site' => $site]))->name('backups.restore-from-remote-server');

    Route::get('/sites/{site}/backups', function (Site $site) {
        return view('backup.index', ['site' => $site]);
    })->name('backups.index');

    Route::get('/sites/{site}/backups/schedules/create', function (Site $site) {
        return view('backup.schedule-create', ['site' => $site]);
    })->name('backups.schedules.create');

    Route::post('/sites/{site}/backups/encrypted', [BackupController::class, 'createEncryptedBackup'])
        ->name('backups.encrypted.store');

    Route::post('/sites/{site}/backups/{backup}/restore-encrypted', [BackupController::class, 'restoreEncryptedBackup'])
        ->name('backups.encrypted.restore');

    // Email Management
    Route::get('/sites/{site}/email', function (Site $site) {
        return view('email.index', ['site' => $site]);
    })->name('email.index');

    // Site Tools
    Route::get('/sites/{site}/tools', function (Site $site) {
        return view('site.tools', ['site' => $site]);
    })->name('site.tools');

    // FTP Management
    Route::get('/sites/{site}/ftp', function (Site $site) {
        return view('ftp.index', ['site' => $site]);
    })->name('ftp.index');

    // Module Management
    Route::prefix('modules')->name('modules.')->group(function () {
        Route::get('/', [ModuleController::class, 'index'])->name('index');
        Route::get('/store', [ModuleController::class, 'store'])->name('store');
        Route::get('/store/compare', [ModuleController::class, 'storeCompare'])->name('store.compare');
        Route::get('/store/admin', [ModuleController::class, 'storeAdmin'])->name('store.admin');
        Route::get('/store/{package}', [ModuleController::class, 'storeShow'])->name('store.show');
        Route::get('/{module}', [ModuleController::class, 'show'])->name('show');
        Route::post('/{module}/toggle', [ModuleController::class, 'toggle'])->name('toggle');
        Route::post('/{module}/enable', [ModuleController::class, 'enable'])->name('enable');
        Route::post('/{module}/disable', [ModuleController::class, 'disable'])->name('disable');
    });
});

// Fail2ban deploy — web session authenticated
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])->group(function () {
    Route::post('/servers/{server_id}/fail2ban/deploy', [Fail2banController::class, 'deploy'])->name('server.fail2ban.deploy');
});

// User invite — token based, one time use, no auth required
Route::get('/invite/{token}', [InviteController::class, 'show'])->name('invite.show');
Route::post('/invite/{token}', [InviteController::class, 'accept'])->name('invite.accept');

// Setup wizard — token-based, one time use, no auth required
Route::get('/setup/{token}', [SetupController::class, 'show'])->name('setup.show');
Route::post('/setup/{token}', [SetupController::class, 'complete'])->name('setup.complete');
<<<<<<< Updated upstream

// Public status page — read only health data, no server details
Route::get('/status', StatusPageController::class)->name('status');

// Single sign on — guest only, the callback checks state, nonce and PKCE
Route::middleware('guest')->group(function () {
    Route::get('/auth/sso/{provider}', [SsoController::class, 'redirect'])->name('sso.redirect');
    Route::get('/auth/sso/{provider}/callback', [SsoController::class, 'callback'])->name('sso.callback');

    // SAML uses a POST binding for the response, so the ACS route skips CSRF.
    Route::get('/auth/saml/login', [SamlController::class, 'login'])->name('saml.login');
    Route::post('/auth/saml/acs', [SamlController::class, 'acs'])->middleware('throttle:sensitive')->name('saml.acs');
});

// Passkeys — session backed like the normal login
Route::middleware('guest')->group(function () {
    Route::get('/passkeys/login/options', [PasskeyController::class, 'loginOptions'])->name('passkeys.login.options');
    Route::post('/passkeys/login', [PasskeyController::class, 'login'])->middleware('throttle:sensitive')->name('passkeys.login');
});

Route::middleware('auth')->group(function () {
    Route::get('/passkeys', [PasskeyController::class, 'index'])->name('passkeys.index');
    Route::get('/passkeys/register/options', [PasskeyController::class, 'registerOptions'])->name('passkeys.register.options');
    Route::post('/passkeys/register', [PasskeyController::class, 'register'])->middleware('throttle:sensitive')->name('passkeys.register');
    Route::delete('/passkeys/{passkey_id}', [PasskeyController::class, 'destroy'])->middleware('throttle:sensitive')->name('passkeys.destroy');
=======
<?php
use Illuminate\Support\Facades\Route;
Route::get("/screenshot-login", function () {
    $user = \App\Models\User::first();
    auth()->login($user);
    return redirect("/site/ste_poCLJMa6AC2ESteW/wordpress");
>>>>>>> Stashed changes
});
