<?php

namespace App\Models;

use App\Services\DomainNameService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Site Model
 *
 * @property int $id
 * @property string $site_id
 * @property int $server_id
 * @property string $domain
 * @property string $username
 * @property string $password
 * @property string $database
 * @property string|null $basepath
 * @property string|null $repository
 * @property string|null $branch
 * @property string|null $node_script
 * @property int|null $node_port
 * @property bool $node_status
 * @property string|null $python_script
 * @property int|null $python_port
 * @property bool $python_status
 * @property string|null $ruby_script
 * @property int|null $ruby_port
 * @property bool $ruby_status
 * @property string|null $dotnet_script
 * @property int|null $dotnet_port
 * @property bool $dotnet_status
 * @property string|null $queue_name
 * @property int|null $queue_processes
 * @property bool $queue_status
 * @property string $php
 * @property string|null $supervisor
 * @property string|null $nginx
 * @property string|null $deploy
 * @property string|null $build_command
 * @property string|null $publish_dir
 * @property bool $panel
 * @property bool $https_redirect
 * @property bool $hsts
 * @property int|null $hsts_max_age
 * @property string|null $min_tls_version
 * @property string|null $canonical_mode
 * @property array<int, string>|null $waf_blocked_ips
 * @property array<int, mixed>|null $http_headers
 * @property array<int, mixed>|null $nginx_directives
 * @property array<int, mixed>|null $mime_types
 * @property string|null $nginx_upload_limit
 * @property int|null $request_timeout
 * @property array<string, mixed>|null $cors
 * @property bool $proxy_headers
 * @property string|null $proxy_target
 * @property bool $http2
 * @property bool $http3
 * @property string $compression_mode
 * @property bool $browser_cache
 * @property int|null $preview_port
 * @property bool $maintenance_mode
 * @property array<int, string>|null $maintenance_bypass_ips
 * @property array<int, string>|null $error_pages
 * @property array<int, mixed>|null $redirects
 * @property bool $suspended
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Server|null $server
 * @property-read Collection<int, Alias> $aliases
 * @property-read Collection<int, SiteEnvVariable> $envVariables
 * @property-read string $display_domain
 */
class Site extends Model
{
    /** @use HasFactory<Factory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'site_id',
        'server_id',
        'domain',
        'username',
        'password',
        'database',
        'basepath',
        'repository',
        'branch',
        'php',
        'node_script',
        'node_port',
        'node_status',
        'python_script',
        'python_port',
        'python_status',
        'ruby_script',
        'ruby_port',
        'ruby_status',
        'dotnet_script',
        'dotnet_port',
        'dotnet_status',
        'queue_name',
        'queue_processes',
        'queue_status',
        'supervisor_auto_restart',
        'php_memory_limit',
        'php_upload_max_filesize',
        'php_max_execution_time',
        'php_max_input_vars',
        'php_post_max_size',
        'opcache_enabled',
        'supervisor',
        'nginx',
        'deploy',
        'build_command',
        'publish_dir',
        'panel',
        'https_redirect',
        'hsts',
        'hsts_max_age',
        'min_tls_version',
        'directory_listing',
        'index_order',
        'rewrite_rules',
        'http_headers',
        'nginx_directives',
        'mime_types',
        'nginx_upload_limit',
        'request_timeout',
        'cors',
        'proxy_headers',
        'proxy_target',
        'http2',
        'http3',
        'compression_mode',
        'browser_cache',
        'page_cache_ttl',
        'canonical_mode',
        'waf_blocked_ips',
        'preview_port',
        'maintenance_mode',
        'maintenance_bypass_ips',
        'error_pages',
        'redirects',
        'suspended',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'id',
        'password',
        'database',
        'created_at',
        'updated_at',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'panel' => 'boolean',
        'https_redirect' => 'boolean',
        'hsts' => 'boolean',
        'hsts_max_age' => 'integer',
        'opcache_enabled' => 'boolean',
        'min_tls_version' => 'string',
        'waf_blocked_ips' => 'array',
        'directory_listing' => 'boolean',
        'index_order' => 'string',
        'rewrite_rules' => 'array',
        'http_headers' => 'array',
        'nginx_directives' => 'array',
        'mime_types' => 'array',
        'nginx_upload_limit' => 'string',
        'request_timeout' => 'integer',
        'cors' => 'array',
        'proxy_headers' => 'boolean',
        'http2' => 'boolean',
        'http3' => 'boolean',
        'compression_mode' => 'string',
        'browser_cache' => 'boolean',
        'page_cache_ttl' => 'integer',
        'preview_port' => 'integer',
        'node_port' => 'integer',
        'node_status' => 'boolean',
        'python_port' => 'integer',
        'python_status' => 'boolean',
        'ruby_port' => 'integer',
        'ruby_status' => 'boolean',
        'dotnet_port' => 'integer',
        'dotnet_status' => 'boolean',
        'queue_processes' => 'integer',
        'queue_status' => 'boolean',
        'supervisor_auto_restart' => 'boolean',
        'maintenance_mode' => 'boolean',
        'maintenance_bypass_ips' => 'array',
        'error_pages' => 'array',
        'redirects' => 'array',
        'suspended' => 'boolean',
        'server_id' => 'integer',
        'password' => 'encrypted',
        'database' => 'encrypted',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get the server that owns the site.
     *
     * @return BelongsTo<Server, $this>
     */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    /**
     * Use site_id (UUID) as the route model binding key.
     */
    public function getRouteKeyName(): string
    {
        return 'site_id';
    }

    /**
     * Get all aliases for this site.
     *
     * @return HasMany<Alias, $this>
     */
    public function aliases(): HasMany
    {
        return $this->hasMany(Alias::class);
    }

    /**
     * Get all panel managed environment variables for this site.
     *
     * @return HasMany<SiteEnvVariable, $this>
     */
    public function envVariables(): HasMany
    {
        return $this->hasMany(SiteEnvVariable::class);
    }

    /**
     * Get the deploy key used for Git operations of this site.
     *
     * @return HasOne<SiteDeployKey, $this>
     */
    public function deployKey(): HasOne
    {
        return $this->hasOne(SiteDeployKey::class, 'site_id', 'site_id');
    }

    /**
     * Get the push webhook used for automatic publishes of this site.
     *
     * @return HasOne<SitePushWebhook, $this>
     */
    public function pushWebhook(): HasOne
    {
        return $this->hasOne(SitePushWebhook::class, 'site_id', 'site_id');
    }

    /**
     * Get all domains for this site.
     *
     * @return HasMany<Domain, $this>
     */
    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class, 'site_id', 'site_id');
    }

    /**
     * Get the primary domain for this site.
     */
    /** @return HasOne<Domain, $this> */
    public function primaryDomain(): HasOne
    {
        return $this->hasOne(Domain::class, 'site_id', 'site_id')->where('is_primary', true);
    }

    /**
     * Get all cron jobs for this site.
     *
     * @return HasMany<CronJob, $this>
     */
    public function cronJobs(): HasMany
    {
        return $this->hasMany(CronJob::class);
    }

    /**
     * Get all email accounts for this site.
     *
     * @return HasMany<EmailAccount, $this>
     */
    public function emailAccounts(): HasMany
    {
        return $this->hasMany(EmailAccount::class);
    }

    /** @return HasMany<EmailForwarder, $this> */
    public function emailForwarders(): HasMany
    {
        return $this->hasMany(EmailForwarder::class);
    }

    /** @return HasMany<EmailDkimKey, $this> */
    public function emailDkimKeys(): HasMany
    {
        return $this->hasMany(EmailDkimKey::class);
    }

    /**
     * Get all FTP users for this site.
     *
     * @return HasMany<FtpUser, $this>
     */
    public function ftpUsers(): HasMany
    {
        return $this->hasMany(FtpUser::class);
    }

    /**
     * Check if this is a panel site.
     */
    public function isPanel(): bool
    {
        return $this->panel === true;
    }

    /**
     * Check if this site is suspended.
     */
    public function isSuspended(): bool
    {
        return $this->suspended === true;
    }

    /**
     * Check if site has a Git repository configured.
     */
    public function hasRepository(): bool
    {
        return ! empty($this->repository);
    }

    /**
     * Get the root path for the site.
     */
    public function getRootPathAttribute(): string
    {
        return "/home/{$this->username}/{$this->domain}";
    }

    /**
     * Get the full public path for the site.
     */
    public function getPublicPathAttribute(): string
    {
        return $this->rootpath.($this->basepath ?? '/public');
    }

    /**
     * Readable name for the panel. Storage and nginx keep the punycode form.
     */
    public function getDisplayDomainAttribute(): string
    {
        return app(DomainNameService::class)->display((string) $this->domain);
    }

    /**
     * Scope a query to only include non-panel sites.
     */
    /**
     * @param  Builder<Site>  $query
     * @return Builder<Site>
     */
    public function scopeNonPanel($query): Builder
    {
        return $query->where('panel', false);
    }

    /**
     * Scope a query to only include sites by PHP version.
     */
    /**
     * @param  Builder<Site>  $query
     * @return Builder<Site>
     */
    public function scopeByPhpVersion($query, string $version): Builder
    {
        return $query->where('php', $version);
    }

    /**
     * Scope a query to only include sites with repositories.
     */
    /**
     * @param  Builder<Site>  $query
     * @return Builder<Site>
     */
    public function scopeWithRepository($query): Builder
    {
        return $query->whereNotNull('repository');
    }

    /**
     * Scope a query to only include sites belonging to a specific server.
     */
    /**
     * @param  Builder<Site>  $query
     * @return Builder<Site>
     */
    public function scopeOnServer($query, int $serverId): Builder
    {
        return $query->where('server_id', $serverId);
    }
}
