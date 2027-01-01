<?php

use App\Http\Controllers\Api\AppCatalogController;
use App\Http\Controllers\Api\CanonicalHostController;
use App\Http\Controllers\Api\CloudflareDnsSyncController;
use App\Http\Controllers\Api\ConfigFileController;
use App\Http\Controllers\Api\DatabaseImportController;
use App\Http\Controllers\Api\DatabaseMetricsController;
use App\Http\Controllers\Api\DatabaseUserPrivilegeController;
use App\Http\Controllers\Api\DeployController;
use App\Http\Controllers\Api\DiskMountController;
use App\Http\Controllers\Api\DnsExportController;
use App\Http\Controllers\Api\DnsImportController;
use App\Http\Controllers\Api\DomainAvailabilityController;
use App\Http\Controllers\Api\DomainRegistrarController;
use App\Http\Controllers\Api\DotNetRuntimeController;
use App\Http\Controllers\Api\ErrorPagesController;
use App\Http\Controllers\Api\FailoverWatchController;
use App\Http\Controllers\Api\GitHubPushWebhookController;
use App\Http\Controllers\Api\HostingPlanController;
use App\Http\Controllers\Api\HttpProtocolController;
use App\Http\Controllers\Api\ImageConversionController;
use App\Http\Controllers\Api\LogManagerController;
use App\Http\Controllers\Api\MigrationImportController;
use App\Http\Controllers\Api\ModuleController;
use App\Http\Controllers\Api\ModuleReviewController;
use App\Http\Controllers\Api\NodeRuntimeController;
use App\Http\Controllers\Api\PhpSettingsController;
use App\Http\Controllers\Api\PythonRuntimeController;
use App\Http\Controllers\Api\QueueWorkerController;
use App\Http\Controllers\Api\ResellerController;
use App\Http\Controllers\Api\RewriteRulesController;
use App\Http\Controllers\Api\RubyRuntimeController;
use App\Http\Controllers\Api\SiteDeployKeyController;
use App\Http\Controllers\Api\SiteFileTransferController;
use App\Http\Controllers\Api\SiteHealthController;
use App\Http\Controllers\Api\SitePushWebhookController;
use App\Http\Controllers\Api\SiteTemplateController;
use App\Http\Controllers\Api\SiteTransferController;
use App\Http\Controllers\Api\SiteWafController;
use App\Http\Controllers\Api\TwoFactorAuthController;
use App\Http\Controllers\Api\UserSiteController;
use App\Http\Controllers\Api\WebhookController;
use App\Http\Controllers\Api\WpStagingController;
use App\Http\Controllers\Api\ZoneTemplateController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\CronExecutionController;
use App\Http\Controllers\DatabaseController;
use App\Http\Controllers\EmailController;
use App\Http\Controllers\FtpController;
use App\Http\Controllers\Server\DiskController;
use App\Http\Controllers\Server\Fail2banController;
use App\Http\Controllers\Server\MailProtocolController;
use App\Http\Controllers\Server\MonitoringController;
use App\Http\Controllers\Server\PackagesController;
use App\Http\Controllers\Server\ProcessController;
use App\Http\Controllers\ServerController;
use App\Http\Controllers\ServerMetricsController;
use App\Http\Controllers\Site\AliasController;
use App\Http\Controllers\Site\CredentialController;
use App\Http\Controllers\Site\MailIpReputationController;
use App\Http\Controllers\Site\MailQuarantineController;
use App\Http\Controllers\Site\MailQueueController;
use App\Http\Controllers\Site\MailRateLimitController;
use App\Http\Controllers\Site\MailSendBlockController;
use App\Http\Controllers\Site\MailStatusController;
use App\Http\Controllers\Site\SshKeyController;
use App\Http\Controllers\SiteController;
use App\Http\Middleware\EmergencyBlock;
use App\Models\Server;
use App\Models\Site;
use App\Services\DomainService;
use App\Services\DrRunbookService;
use App\Services\FileIntegrityService;
use App\Services\NoisyTenantService;
use App\Services\UptimeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

// Health check endpoint
Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'timestamp' => now()->toIso8601String(),
    ]);
});

// Signed GitHub push hook. No panel login, each site has its own secret.
Route::post('/webhooks/github/push/{site_id}', [GitHubPushWebhookController::class, 'handle'])
    ->middleware('throttle:30,1');

// All protected routes
Route::middleware(['api.unified-auth'])->group(function () {

    // Sites shared with the signed in user
    Route::get('/me/sites', [UserSiteController::class, 'index']);

    // Servers
    Route::get('/servers', [ServerController::class, 'index']);
    Route::get('/support-tickets', [SupportTicketController::class, 'index']);
    Route::post('/support-tickets', [SupportTicketController::class, 'store'])->middleware('idempotency')->middleware('throttle:sensitive');
    Route::get('/support-tickets/{ticket}', [SupportTicketController::class, 'show']);
    Route::patch('/support-tickets/{ticket}', [SupportTicketController::class, 'update'])->middleware('throttle:sensitive');
    Route::delete('/support-tickets/{ticket}', [SupportTicketController::class, 'destroy'])->middleware('throttle:sensitive');
    Route::get('/module-reviews', [ModuleReviewController::class, 'index']);
    Route::post('/module-reviews', [ModuleReviewController::class, 'store'])->middleware('idempotency')->middleware('throttle:sensitive');
    Route::patch('/module-reviews/{review}', [ModuleReviewController::class, 'update'])->middleware('throttle:sensitive');
    Route::delete('/module-reviews/{review}', [ModuleReviewController::class, 'destroy'])->middleware('throttle:sensitive');
    Route::post('/servers', [ServerController::class, 'create'])->middleware('idempotency')->middleware('throttle:sensitive');
    Route::get('/servers/panel', [ServerController::class, 'panel']);
    Route::patch('/servers/panel/domain', [ServerController::class, 'paneldomain']);
    Route::post('/servers/panel/ssl', [ServerController::class, 'panelssl']);

    // Noisy tenant, capacity & batch metrics (must be before {server_id} routes)
    Route::get('/servers/noisy-tenants', fn (NoisyTenantService $noisy) => response()->json(
        $noisy->getNoisyTenants()
    ));
    Route::get('/servers/capacity-plan', fn (NoisyTenantService $noisy) => response()->json(
        $noisy->getCapacityPlan()
    ));
    Route::get('/servers/metrics/batch', [ServerMetricsController::class, 'getBatchMetrics']);

    Route::delete('/servers/{server_id}', [ServerController::class, 'destroy']);
    Route::get('/servers/{server_id}', [ServerController::class, 'show']);
    Route::patch('/servers/{server_id}', [ServerController::class, 'edit']);
    Route::get('/servers/{server_id}/ping', [ServerController::class, 'ping']);
    Route::get('/servers/{server_id}/healthy', [ServerController::class, 'healthy']);
    Route::post('/servers/{server_id}/malware-scan', [MonitoringController::class, 'malwareScan']);
    Route::get('/servers/{server_id}/metrics', [ServerMetricsController::class, 'getChartData']);
    Route::post('/servers/{server_id}/rootreset', [ServerController::class, 'rootreset']);
    Route::post('/servers/{server_id}/servicerestart/{service}', [ServerController::class, 'servicerestart']);
    Route::get('/servers/{server_id}/sites', [ServerController::class, 'sites']);
    Route::get('/servers/{server_id}/domains', [ServerController::class, 'domains']);
    Route::get('/servers/{server_id}/fail2ban', [ServerController::class, 'fail2ban']);
    Route::get('/servers/{server_id}/failover-health', [FailoverWatchController::class, 'health']);
    Route::post('/servers/{server_id}/drift-baseline', [FailoverWatchController::class, 'capture'])->middleware('idempotency');
    Route::post('/servers/{server_id}/drift-check', [FailoverWatchController::class, 'check']);
    Route::get('/servers/{server_id}/mail-protocols', [MailProtocolController::class, 'show']);
    Route::put('/servers/{server_id}/mail-protocols', [MailProtocolController::class, 'update']);
    Route::get('/servers/{server_id}/packages', [PackagesController::class, 'index']);
    Route::post('/servers/{server_id}/packages/install', [PackagesController::class, 'install'])->middleware('throttle:ssh');
    Route::post('/servers/{server_id}/packages/uninstall', [PackagesController::class, 'uninstall'])->middleware('throttle:ssh');
    Route::get('/servers/{server_id}/services', [MonitoringController::class, 'listServices']);
    Route::post('/servers/{server_id}/services/manage', [MonitoringController::class, 'manageService']);
    Route::get('/servers/{server_id}/processes', [ProcessController::class, 'index']);
    Route::get('/servers/{server_id}/disks', [DiskController::class, 'index']);
    Route::patch('/servers/{server_id}/disks/mounts', [DiskMountController::class, 'editMount'])->middleware('idempotency');
    Route::post('/servers/{server_id}/disks/mounts/apply', [DiskMountController::class, 'applyMount'])->middleware('idempotency');
    Route::post('/servers/{server_id}/disks/mounts/remove', [DiskMountController::class, 'removeMount'])->middleware('idempotency');
    Route::post('/servers/{server_id}/disks/mounts/backup-restore', [DiskMountController::class, 'restoreBackup'])->middleware('idempotency');
    Route::post('/servers/{server_id}/disks/partitions', [DiskMountController::class, 'createPartition'])->middleware('idempotency');
    Route::post('/servers/{server_id}/processes/kill', [ProcessController::class, 'kill'])->middleware('throttle:ssh');

    Route::get('/servers/{server_id}/uptime', fn (string $server_id, UptimeService $uptime) => response()->json(
        $uptime->getTimeline(Server::where('server_id', $server_id)->firstOrFail(), (int) request()->get('days', 7))
    ));
    Route::get('/servers/{server_id}/resource-usage', fn (string $server_id, NoisyTenantService $noisy) => response()->json(
        $noisy->getResourceUsage(Server::where('server_id', $server_id)->firstOrFail())
    ));

    // Fail2ban endpoints
    Route::get('/servers/{server_id}/fail2ban/jails', [Fail2banController::class, 'jails']);
    Route::get('/servers/{server_id}/fail2ban/jails/{jail}', [Fail2banController::class, 'jailStatus']);
    Route::post('/servers/{server_id}/fail2ban/ban', [Fail2banController::class, 'banIp']);
    Route::post('/servers/{server_id}/fail2ban/unban', [Fail2banController::class, 'unbanIp']);
    Route::get('/servers/{server_id}/fail2ban/check/{ip}', [Fail2banController::class, 'checkIp']);
    Route::get('/servers/{server_id}/fail2ban/stats', [Fail2banController::class, 'stats']);
    Route::get('/servers/{server_id}/fail2ban/logs', [Fail2banController::class, 'logs']);
    Route::post('/servers/{server_id}/fail2ban/whitelist', [Fail2banController::class, 'whitelistIp']);
    Route::get('/servers/{server_id}/fail2ban/whitelist', [Fail2banController::class, 'getWhitelist']);
    Route::post('/servers/{server_id}/fail2ban/deploy', [Fail2banController::class, 'deploy']);
    // fail2banDeploy removed - relied on deleted SSHService

    // Domain API endpoints
    Route::post('/domains/availability', [DomainAvailabilityController::class, 'check']);
    Route::get('/domains/registrars', [DomainRegistrarController::class, 'providers']);
    Route::post('/domains/register', [DomainRegistrarController::class, 'register']);
    Route::post('/domains/transfer', [DomainRegistrarController::class, 'transfer']);
    Route::post('/domains/nameservers', [DomainRegistrarController::class, 'nameservers']);
    Route::post('/domains/glue-records', [DomainRegistrarController::class, 'glueRecords']);
    Route::get('/domains', fn (DomainService $domains) => response()->json(
        $domains->getAllDomains()
    ));
    Route::get('/domains/{domain_id}', fn (string $domain_id, DomainService $domains) => response()->json(
        $domains->getDomainById($domain_id) ?? ['error' => 'Domain not found']
    ));
    Route::post('/domains', fn (Request $request, DomainService $domains) => response()->json(
        $domains->createDomain($request->all()), 201
    ));
    Route::put('/domains/{domain_id}', fn (string $domain_id, Request $request, DomainService $domains) => response()->json(
        $domains->updateDomain($domains->getDomainById($domain_id), $request->all())
    ));
    Route::delete('/domains/{domain_id}', fn (string $domain_id, DomainService $domains) => response()->json(
        ['deleted' => $domains->deleteDomain($domains->getDomainById($domain_id))]
    ));
    Route::get('/domains/{domain_id}/dns/export', [DnsExportController::class, 'show']);
    Route::get('/domains/{domain_id}/dns/cloudflare/preview', [CloudflareDnsSyncController::class, 'preview']);
    Route::post('/domains/{domain_id}/dns/cloudflare/sync', [CloudflareDnsSyncController::class, 'sync'])->middleware('idempotency');
    Route::post('/domains/{domain_id}/dns/import/preview', [DnsImportController::class, 'preview']);
    Route::post('/domains/{domain_id}/dns/import', [DnsImportController::class, 'store']);
    Route::get('/dns/templates', [ZoneTemplateController::class, 'index']);
    Route::post('/domains/{domain_id}/dns/templates', [ZoneTemplateController::class, 'store']);
    Route::post('/domains/{domain_id}/dns/templates/apply', [ZoneTemplateController::class, 'apply']);

    // Cron Job Execution endpoints
    Route::post('/cron-executions', [CronExecutionController::class, 'store']);
    Route::patch('/cron-executions/{execution}', [CronExecutionController::class, 'update']);
    Route::get('/cron-jobs/{cronJob}/executions', [CronExecutionController::class, 'index']);
    Route::get('/cron-executions/{execution}', [CronExecutionController::class, 'show']);
    Route::delete('/cron-executions/{execution}', [CronExecutionController::class, 'destroy']);

    // Curated app catalog
    Route::get('/apps', [AppCatalogController::class, 'index'])->middleware(EmergencyBlock::class);
    Route::post('/apps/{key}/install', [AppCatalogController::class, 'install'])
        ->middleware('idempotency')->middleware('throttle:sensitive');

    // Sites
    Route::get('/sites', [SiteController::class, 'index']);
    Route::post('/sites', [SiteController::class, 'create'])->middleware('idempotency')->middleware('throttle:sensitive');
    Route::get('/sites/templates', [SiteTemplateController::class, 'index']);
    Route::post('/sites/templates', [SiteTemplateController::class, 'store']);
    Route::delete('/sites/templates/{id}', [SiteTemplateController::class, 'destroy'])->whereNumber('id');
    Route::post('/sites/{site_id}/clone', [SiteController::class, 'clone'])->middleware('idempotency')->middleware('throttle:sensitive');
    Route::post('/sites/{site_id}/transfer', [SiteTransferController::class, 'transfer']);
    Route::patch('/sites/{site_id}', [SiteController::class, 'edit']);
    Route::delete('/sites/{site_id}', [SiteController::class, 'destroy']);
    Route::get('/sites/{site_id}', [SiteController::class, 'show']);
    Route::get('/sites/{site_id}/rewrite-rules', [RewriteRulesController::class, 'index']);
    Route::put('/sites/{site_id}/rewrite-rules', [RewriteRulesController::class, 'update']);
    Route::post('/sites/{site_id}/ssl', [SiteController::class, 'ssl']);
    Route::post('/sites/{site_id}/ssl/replace', [SiteController::class, 'replaceSsl']);
    Route::post('/sites/{site_id}/ssl/revoke', [SiteController::class, 'revokeSsl']);
    Route::post('/sites/{site_id}/ssl/import', [SiteController::class, 'importSsl']);
    Route::post('/sites/{site_id}/ssl/wildcard', [SiteController::class, 'wildcardSsl']);
    Route::post('/sites/{site_id}/reset/ssh', [CredentialController::class, 'resetSsh']);
    Route::post('/sites/{site_id}/reset/db', [CredentialController::class, 'resetDb']);

    // WordPress staging
    Route::get('/sites/{site_id}/wordpress/{wordpress}/staging', [WpStagingController::class, 'index']);
    Route::post('/sites/{site_id}/wordpress/{wordpress}/staging', [WpStagingController::class, 'create'])->middleware('idempotency');
    Route::post('/sites/{site_id}/wordpress/{wordpress}/staging/{staging}/push', [WpStagingController::class, 'push'])->middleware('idempotency');
    Route::delete('/sites/{site_id}/wordpress/{wordpress}/staging/{staging}', [WpStagingController::class, 'destroy'])->middleware('idempotency');

    // App config files in the site document root
    Route::get('/sites/{site_id}/config-files/{file}', [ConfigFileController::class, 'show']);
    Route::put('/sites/{site_id}/config-files/{file}', [ConfigFileController::class, 'update']);
    Route::post('/sites/{site_id}/config-files/{file}/restore', [ConfigFileController::class, 'restore']);

    // Image conversion in the site folder
    Route::post('/sites/{site_id}/files/image-convert', [ImageConversionController::class, 'convert']);

    // Copy or move one file between two site folders
    Route::post('/sites/{site_id}/files/copy-to-site', [SiteFileTransferController::class, 'copy']);
    Route::post('/sites/{site_id}/files/move-to-site', [SiteFileTransferController::class, 'move']);

    // SSH Key Management
    Route::get('/sites/{site_id}/ssh-keys', [SshKeyController::class, 'index']);
    Route::post('/sites/{site_id}/ssh-keys', [SshKeyController::class, 'store']);
    Route::delete('/sites/{site_id}/ssh-keys/{key_id}', [SshKeyController::class, 'destroy']);

    Route::get('/sites/{site_id}/aliases', [AliasController::class, 'index']);
    Route::post('/sites/{site_id}/aliases', [AliasController::class, 'store']);
    Route::delete('/sites/{site_id}/aliases/{alias_id}', [AliasController::class, 'destroy']);

    // Site Health
    Route::get('/sites/{site_id}/preferred-domain', [CanonicalHostController::class, 'show']);
    Route::put('/sites/{site_id}/preferred-domain', [CanonicalHostController::class, 'update']);

    // HTTP protocol flags
    Route::get('/sites/{site_id}/http-protocols', [HttpProtocolController::class, 'show']);
    Route::put('/sites/{site_id}/http-protocols', [HttpProtocolController::class, 'update']);

    // Site request filter
    Route::get('/sites/{site_id}/waf-filter', [SiteWafController::class, 'show']);
    Route::put('/sites/{site_id}/waf-filter', [SiteWafController::class, 'update']);

    // PHP settings
    Route::get('/sites/{site_id}/php-settings', [PhpSettingsController::class, 'show']);
    Route::put('/sites/{site_id}/php-settings', [PhpSettingsController::class, 'update']);

    // Node.js runtime
    Route::get('/sites/{site_id}/node-runtime', [NodeRuntimeController::class, 'show']);
    Route::post('/sites/{site_id}/node-runtime', [NodeRuntimeController::class, 'run']);

    // Python runtime
    Route::get('/sites/{site_id}/python-runtime', [PythonRuntimeController::class, 'show']);
    Route::post('/sites/{site_id}/python-runtime', [PythonRuntimeController::class, 'run']);

    // Ruby runtime
    Route::get('/sites/{site_id}/ruby-runtime', [RubyRuntimeController::class, 'show']);
    Route::post('/sites/{site_id}/ruby-runtime', [RubyRuntimeController::class, 'run']);

    // .NET runtime
    Route::get('/sites/{site_id}/dotnet-runtime', [DotNetRuntimeController::class, 'show']);
    Route::post('/sites/{site_id}/dotnet-runtime', [DotNetRuntimeController::class, 'run']);

    // Queue worker
    Route::get('/sites/{site_id}/queue-worker', [QueueWorkerController::class, 'show']);
    Route::post('/sites/{site_id}/queue-worker', [QueueWorkerController::class, 'run']);

    Route::get('/sites/{site_id}/health', [SiteHealthController::class, 'check']);
    Route::post('/sites/{site_id}/file-scan', [SiteHealthController::class, 'fileScan']);
    Route::get('/sites/{site_id}/file-scans', [SiteHealthController::class, 'fileScans']);

    // File Integrity
    Route::post('/sites/{site_id}/integrity/baseline', fn (string $site_id, FileIntegrityService $integrity) => response()->json(
        $integrity->generateBaseline(Site::where('site_id', $site_id)->firstOrFail())
    ));
    Route::get('/sites/{site_id}/integrity/verify', fn (string $site_id, FileIntegrityService $integrity) => response()->json(
        $integrity->verify(Site::where('site_id', $site_id)->firstOrFail())
    ));

    // Deployments
    Route::post('/sites/{site_id}/deploy', [DeployController::class, 'deploy'])->middleware('idempotency');
    Route::get('/sites/{site_id}/deploy-key', [SiteDeployKeyController::class, 'show']);
    Route::post('/sites/{site_id}/deploy-key', [SiteDeployKeyController::class, 'store']);
    Route::delete('/sites/{site_id}/deploy-key', [SiteDeployKeyController::class, 'destroy']);
    Route::get('/sites/{site_id}/deployments', [DeployController::class, 'history']);
    Route::post('/sites/{site_id}/deployments/{deployment}/rollback', [DeployController::class, 'rollback'])->middleware('idempotency');
    Route::post('/sites/{site_id}/release/activate', [DeployController::class, 'activateRelease'])->middleware('idempotency');
    Route::post('/sites/{site_id}/release/rollback', [DeployController::class, 'rollbackRelease'])->middleware('idempotency');
    Route::get('/sites/{site_id}/push-webhook', [SitePushWebhookController::class, 'show']);
    Route::post('/sites/{site_id}/push-webhook', [SitePushWebhookController::class, 'store'])->middleware('idempotency');
    Route::patch('/sites/{site_id}/push-webhook', [SitePushWebhookController::class, 'update']);
    Route::delete('/sites/{site_id}/push-webhook', [SitePushWebhookController::class, 'destroy']);
    Route::post('/sites/{site_id}/preview/pr', [DeployController::class, 'createPrPreview'])->middleware('idempotency');
    Route::delete('/sites/{site_id}/preview/pr/{pull_request}', [DeployController::class, 'removePrPreview'])->middleware('idempotency');
    Route::get('/sites/{site_id}/git-history', [DeployController::class, 'gitHistory']);

    // Email Management
    Route::get('/sites/{site_id}/email/accounts', [EmailController::class, 'indexAccounts']);
    Route::post('/sites/{site_id}/email/accounts', [EmailController::class, 'createAccount']);
    Route::patch('/sites/{site_id}/email/accounts/{account_id}', [EmailController::class, 'updateAccount']);
    Route::delete('/sites/{site_id}/email/accounts/{account_id}', [EmailController::class, 'deleteAccount']);
    Route::get('/sites/{site_id}/email/accounts/{account_id}/quota', [EmailController::class, 'getQuota']);
    Route::get('/sites/{site_id}/email/accounts/{account_id}/aliases', [EmailController::class, 'indexAliases']);
    Route::post('/sites/{site_id}/email/accounts/{account_id}/aliases', [EmailController::class, 'createAlias']);
    Route::post('/sites/{site_id}/email/accounts/{account_id}/autoresponder', [EmailController::class, 'setAutoresponder']);

    Route::get('/sites/{site_id}/email/forwarders', [EmailController::class, 'indexForwarders']);
    Route::post('/sites/{site_id}/email/forwarders', [EmailController::class, 'createForwarder']);
    Route::delete('/sites/{site_id}/email/forwarders/{forwarder_id}', [EmailController::class, 'deleteForwarder']);

    Route::delete('/sites/{site_id}/email/aliases/{alias_id}', [EmailController::class, 'deleteAlias']);

    Route::get('/sites/{site_id}/email/mailing-lists', [EmailController::class, 'indexMailingLists']);
    Route::post('/sites/{site_id}/email/mailing-lists', [EmailController::class, 'createMailingList']);
    Route::patch('/sites/{site_id}/email/mailing-lists/{list_id}', [EmailController::class, 'updateMailingList']);
    Route::delete('/sites/{site_id}/email/mailing-lists/{list_id}', [EmailController::class, 'deleteMailingList']);

    Route::post('/sites/{site_id}/email/dkim', [EmailController::class, 'setupDKIM']);
    Route::post('/sites/{site_id}/email/spf', [EmailController::class, 'generateSPF']);
    Route::post('/sites/{site_id}/email/dmarc', [EmailController::class, 'generateDMARC']);

    Route::get('/sites/{site_id}/email/statistics', [EmailController::class, 'getStatistics']);

    Route::post('/sites/{site_id}/email/webmail/install', [EmailController::class, 'installWebmail']);
    Route::post('/sites/{site_id}/email/accounts/{account_id}/webmail', [EmailController::class, 'getWebmailUrl']);
    Route::get('/sites/{site_id}/email/dav', [EmailController::class, 'davDiscovery']);
    Route::post('/sites/{site_id}/email/dav/setup', [EmailController::class, 'setupDav']);
    Route::post('/sites/{site_id}/email/dav/provision', [EmailController::class, 'provisionDav']);
    Route::get('/sites/{site_id}/email/tls', [EmailController::class, 'tlsStatus']);
    Route::post('/sites/{site_id}/email/tls/apply', [EmailController::class, 'applyTls']);
    Route::get('/sites/{site_id}/email/status', [MailStatusController::class, 'status']);
    Route::get('/sites/{site_id}/email/queue', [MailQueueController::class, 'index']);
    Route::post('/sites/{site_id}/email/queue/{queue_id}/hold', [MailQueueController::class, 'hold']);
    Route::post('/sites/{site_id}/email/queue/{queue_id}/release', [MailQueueController::class, 'release']);
    Route::post('/sites/{site_id}/email/queue/{queue_id}/retry', [MailQueueController::class, 'retry']);
    Route::delete('/sites/{site_id}/email/queue/{queue_id}', [MailQueueController::class, 'destroy']);
    Route::get('/sites/{site_id}/email/logs', [MailQueueController::class, 'logs']);
    Route::get('/sites/{site_id}/email/queue/{queue_id}/trace', [MailQueueController::class, 'trace']);
    Route::get('/sites/{site_id}/email/ip-reputation', [MailIpReputationController::class, 'index']);
    Route::get('/sites/{site_id}/email/quarantine', [MailQuarantineController::class, 'index']);
    Route::get('/sites/{site_id}/email/quarantine/{id}', [MailQuarantineController::class, 'show']);
    Route::post('/sites/{site_id}/email/quarantine/{id}/release', [MailQuarantineController::class, 'release']);
    Route::delete('/sites/{site_id}/email/quarantine/{id}', [MailQuarantineController::class, 'destroy']);
    Route::get('/sites/{site_id}/email/rate-limits', [MailRateLimitController::class, 'index']);
    Route::post('/sites/{site_id}/email/rate-limits', [MailRateLimitController::class, 'store']);
    Route::post('/sites/{site_id}/email/rate-limits/check', [MailRateLimitController::class, 'check']);
    Route::post('/sites/{site_id}/email/rate-limits/register', [MailRateLimitController::class, 'register']);
    Route::delete('/sites/{site_id}/email/rate-limits/{id}', [MailRateLimitController::class, 'destroy']);
    Route::get('/sites/{site_id}/email/send-blocks', [MailSendBlockController::class, 'index']);
    Route::post('/sites/{site_id}/email/send-blocks', [MailSendBlockController::class, 'store']);
    Route::delete('/sites/{site_id}/email/send-blocks/{id}', [MailSendBlockController::class, 'destroy']);

}); // end auth:sanctum

Route::middleware(['api.unified-auth'])->group(function () {
    // database
    Route::get('/data', [DatabaseController::class, 'index'])->name('data');
    Route::post('/createdatab', [DatabaseController::class, 'createDatabase'])->name('createdatab');
    Route::post('/createuser', [DatabaseController::class, 'createUser'])->name('createUser');
    Route::post('/linkdatabuser', [DatabaseController::class, 'linkDatabaseUser'])->name('linkdatabuser');
    Route::get('/sites/{site_id}/databases/metrics', [DatabaseMetricsController::class, 'metrics']);
    Route::post('/sites/{site_id}/databases/{database_id}/sql/import/preview', [DatabaseImportController::class, 'preview']);
    Route::post('/sites/{site_id}/databases/{database_id}/sql/import', [DatabaseImportController::class, 'store']);
    Route::post('/sites/{site_id}/databases/links/{link_id}/privileges', [DatabaseUserPrivilegeController::class, 'update']);
});

// File manager routes are defined in web.php (behind auth:sanctum)

Route::middleware(['api.unified-auth'])->group(function () {
    Route::get('logs', [LogManagerController::class, 'index'])->name('api.logs');
    Route::get('logs/search', [LogManagerController::class, 'search'])->name('api.logs.search');
    Route::get('logs/{log}', [LogManagerController::class, 'show'])->name('api.logs.show');
    Route::get('logs/{log}/download', [LogManagerController::class, 'download'])->name('api.logs.download');
    Route::delete('logs/{log}', [LogManagerController::class, 'delete'])->name('api.logs.delete');
});

// Backups + storage — all behind auth
Route::middleware(['api.unified-auth'])->group(function () {
    Route::post('/backups/restore-all', [BackupController::class, 'restoreAll'])->middleware('idempotency');
    Route::post('/backups/point-in-time', [BackupController::class, 'pointInTimeRestore'])->middleware('idempotency');
    Route::post('/backups/{backup_id}/restore-to-site', [BackupController::class, 'restoreToSite'])->middleware('idempotency');
    Route::post('/backups/{backup_id}/restore-to-other-server', [BackupController::class, 'restoreToOtherServer'])->middleware('idempotency');
    Route::post('/backups/{backup_id}/restore-from-remote-server', [BackupController::class, 'restoreFromRemoteServer'])->middleware('idempotency');

    Route::prefix('sites/{site_id}')->group(function () {
        Route::get('/backups', [BackupController::class, 'index']);
        Route::post('/backups/full', [BackupController::class, 'createFullBackup'])->middleware('idempotency');
        Route::post('/backups/incremental', [BackupController::class, 'createIncrementalBackup'])->middleware('idempotency');
        Route::post('/backups/database', [BackupController::class, 'createDatabaseBackup'])->middleware('idempotency');
        Route::get('/backups/stats', [BackupController::class, 'stats']);
        Route::get('/backups/{backup_id}', [BackupController::class, 'show']);
        Route::post('/backups/{backup_id}/restore', [BackupController::class, 'restore'])->middleware('idempotency');
        Route::get('/backups/{backup_id}/download', [BackupController::class, 'download']);
        Route::delete('/backups/{backup_id}', [BackupController::class, 'destroy']);

        Route::get('/backup-schedules', [BackupController::class, 'listSchedules']);
        Route::post('/backup-schedules', [BackupController::class, 'createSchedule']);
        Route::put('/backup-schedules/{schedule_id}', [BackupController::class, 'updateSchedule']);
        Route::delete('/backup-schedules/{schedule_id}', [BackupController::class, 'deleteSchedule']);
    });

    Route::get('/backup-storage-locations', [BackupController::class, 'listStorageLocations']);
    Route::post('/backup-storage-locations', [BackupController::class, 'createStorageLocation']);
    Route::post('/backup-storage-locations/{location_id}/test', [BackupController::class, 'testStorageConnection']);
    Route::delete('/backup-storage-locations/{location_id}', [BackupController::class, 'deleteStorageLocation']);
});

// FTP Management - Site-specific FTP routes
Route::middleware(['api.unified-auth'])->prefix('sites/{site_id}')->group(function () {
    // FTP Users
    Route::get('/ftp/users', [FtpController::class, 'index']);
    Route::post('/ftp/users', [FtpController::class, 'store']);
    Route::get('/ftp/users/{user_id}', [FtpController::class, 'show']);
    Route::put('/ftp/users/{user_id}', [FtpController::class, 'update']);
    Route::delete('/ftp/users/{user_id}', [FtpController::class, 'destroy']);

    // FTP User Actions
    Route::post('/ftp/users/{user_id}/reset-password', [FtpController::class, 'resetPassword']);
    Route::put('/ftp/users/{user_id}/quota', [FtpController::class, 'updateQuota']);
    Route::get('/ftp/users/{user_id}/usage', [FtpController::class, 'getUsageStats']);
    Route::post('/ftp/users/{user_id}/test-connection', [FtpController::class, 'testConnection']);
    Route::get('/ftp/users/{user_id}/connection-info', [FtpController::class, 'getConnectionInfo']);
    Route::post('/ftp/users/{user_id}/enable', [FtpController::class, 'enable']);
    Route::post('/ftp/users/{user_id}/disable', [FtpController::class, 'disable']);
    Route::post('/ftp/users/{user_id}/unlock', [FtpController::class, 'unlock']);

    // FTP Statistics
    Route::get('/ftp/statistics', [FtpController::class, 'getSiteStatistics']);
});

// Custom error pages per site
Route::middleware(['api.unified-auth'])->prefix('sites/{site_id}/error-pages')->group(function () {
    Route::get('/', [ErrorPagesController::class, 'index']);
    Route::put('/', [ErrorPagesController::class, 'update']);
});

// Two-Factor Authentication (2FA)
Route::middleware(['api.unified-auth'])->prefix('user/2fa')->group(function () {
    Route::get('/status', [TwoFactorAuthController::class, 'status']);
    Route::post('/generate-secret', [TwoFactorAuthController::class, 'generateSecret'])->middleware('throttle:sensitive');
    Route::post('/enable', [TwoFactorAuthController::class, 'enable'])->middleware('throttle:sensitive');
    Route::post('/disable', [TwoFactorAuthController::class, 'disable'])->middleware('throttle:sensitive');
    Route::post('/verify', [TwoFactorAuthController::class, 'verify'])->middleware('throttle:sensitive');
    Route::post('/backup-codes/regenerate', [TwoFactorAuthController::class, 'regenerateBackupCodes'])->middleware('throttle:sensitive');
    Route::get('/trusted-devices', [TwoFactorAuthController::class, 'getTrustedDevices']);
    Route::delete('/trusted-devices/{deviceId}', [TwoFactorAuthController::class, 'removeTrustedDevice'])->middleware('throttle:sensitive');
    Route::get('/audit-logs', [TwoFactorAuthController::class, 'getAuditLogs']);
});

// Webhook Management
Route::middleware(['api.unified-auth'])->prefix('webhooks')->group(function () {
    Route::get('/', [WebhookController::class, 'index']);
    Route::post('/', [WebhookController::class, 'store']);
    Route::get('/events', [WebhookController::class, 'events']);
    Route::get('/{webhook}', [WebhookController::class, 'show']);
    Route::patch('/{webhook}', [WebhookController::class, 'update']);
    Route::delete('/{webhook}', [WebhookController::class, 'destroy']);
    Route::post('/{webhook}/test', [WebhookController::class, 'test']);
});

// Module Management API Routes
Route::prefix('modules')->middleware(['api.unified-auth'])->group(function () {
    Route::get('/', [ModuleController::class, 'index']);
    Route::get('/discover', [ModuleController::class, 'discover']);
    Route::get('/compare', [ModuleController::class, 'compare']);
    Route::get('/authors', [ModuleController::class, 'authors']);
    Route::get('/tags', [ModuleController::class, 'tags']);
    Route::get('/recommendations/{package}', [ModuleController::class, 'recommendations']);
    Route::get('/changelog', [ModuleController::class, 'changelog']);
    Route::get('/categories', [ModuleController::class, 'categories']);
    Route::get('/history/{package}', [ModuleController::class, 'history']);
    Route::get('/export', [ModuleController::class, 'export']);
    Route::get('/search', [ModuleController::class, 'search']);
    Route::get('/compatibility-check/{package}', [ModuleController::class, 'compatibilityCheck']);
    Route::get('/license/{package}', [ModuleController::class, 'license']);
    Route::get('/details/{package}', [ModuleController::class, 'details']);
    Route::get('/installed', [ModuleController::class, 'installed']);
    Route::get('/outdated', [ModuleController::class, 'outdated']);
    Route::get('/doctor/{package}', [ModuleController::class, 'doctor']);
    Route::get('/developer-tools', [ModuleController::class, 'developerTools']);
    Route::get('/conflicts/{package}', [ModuleController::class, 'conflicts']);
    Route::get('/stats', [ModuleController::class, 'stats']);
    Route::post('/validate-manifest', [ModuleController::class, 'validateManifest']);
    Route::post('/install', [ModuleController::class, 'install']);
    Route::get('/{module}', [ModuleController::class, 'show']);
    Route::post('/{module}/enable', [ModuleController::class, 'enable']);
    Route::post('/{module}/disable', [ModuleController::class, 'disable']);
    Route::get('/{module}/health', [ModuleController::class, 'checkHealth']);
    Route::get('/compatibility/{package}', [ModuleController::class, 'compatibility']);
    Route::get('/{module}/dependencies', [ModuleController::class, 'checkDependencies']);
});

// Migration import from Plesk, cPanel and DirectAdmin exports
Route::middleware(['api.unified-auth'])->prefix('migrations')->group(function () {
    Route::post('/preview', [MigrationImportController::class, 'preview']);
    Route::post('/preview-file', [MigrationImportController::class, 'previewFile']);
    Route::post('/preview-backup', [MigrationImportController::class, 'previewBackup']);
    Route::post('/import-backup', [MigrationImportController::class, 'importBackup']);
    Route::post('/restore-backup', [MigrationImportController::class, 'restoreBackup']);
    Route::post('/resync-preview', [MigrationImportController::class, 'previewResync']);
    Route::post('/resync', [MigrationImportController::class, 'resync']);
    Route::post('/preview-remote', [MigrationImportController::class, 'previewRemote']);
    Route::post('/import-remote', [MigrationImportController::class, 'importRemote']);
    Route::post('/import', [MigrationImportController::class, 'import']);
});

// Incident Response & Status Page
Route::middleware(['api.unified-auth'])->group(function () {
    Route::get('/incident-runbooks', fn (DrRunbookService $runbook) => response()->json(
        $runbook->getRunbooks()
    ));
    Route::get('/incident-runbooks/{name}', fn (string $name, DrRunbookService $runbook) => response()->json(
        $runbook->getRunbooks()[$name] ?? ['error' => 'Runbook not found']
    ));
    Route::get('/incident-severity-criteria', fn (DrRunbookService $runbook) => response()->json(
        $runbook->getP1P2P3Criteria()
    ));
    Route::get('/incident-response-process', fn (DrRunbookService $runbook) => response()->json(
        $runbook->getIncidentResponseProcess()
    ));
    Route::get('/status-page', fn (DrRunbookService $runbook) => response()->json(
        $runbook->getStatusPageData()
    ));
});

Route::middleware(['api.unified-auth'])->prefix('resellers')->group(function () {
    Route::get('/', [ResellerController::class, 'index']);
    Route::post('/assign', [ResellerController::class, 'assign']);
    Route::post('/remove', [ResellerController::class, 'remove']);
    Route::get('/{reseller_id}/stats', [ResellerController::class, 'stats']);
});

Route::middleware(['api.unified-auth'])->prefix('hosting-plans')->group(function () {
    Route::get('/', [HostingPlanController::class, 'index']);
    Route::post('/', [HostingPlanController::class, 'store']);
    Route::put('/{hosting_plan}', [HostingPlanController::class, 'update']);
    Route::post('/assign', [HostingPlanController::class, 'assign']);
    Route::post('/change', [HostingPlanController::class, 'change']);
});
