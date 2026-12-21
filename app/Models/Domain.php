<?php

namespace App\Models;

use App\Services\DomainNameService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Domain extends Model
{
    /** @use HasFactory<Factory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'domain_id',
        'site_id',
        'domain',
        'purpose',
        'default_ttl',
        'soa_primary_ns',
        'soa_hostmaster',
        'soa_refresh',
        'soa_retry',
        'soa_expire',
        'soa_minimum',
        'expires_at',
        'is_primary',
        'server_id',
    ];

    protected $casts = [
        'default_ttl' => 'integer',
        'soa_refresh' => 'integer',
        'soa_retry' => 'integer',
        'soa_expire' => 'integer',
        'soa_minimum' => 'integer',
        'expires_at' => 'date',
        'is_primary' => 'boolean',
    ];

    /**
     * Get the site that owns the domain.
     *
     * @return BelongsTo<Site, $this>
     */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id', 'site_id');
    }

    /**
     * Get the server for this domain.
     *
     * @return BelongsTo<Server, $this>
     */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class, 'server_id', 'server_id');
    }

    /**
     * Get the DNS records for the domain.
     *
     * @return HasMany<DnsRecord, $this>
     */
    public function dnsRecords(): HasMany
    {
        return $this->hasMany(DnsRecord::class, 'domain_id', 'domain_id');
    }

    /**
     * Scope to get only primary domains.
     */
    /**
     * @param  Builder<Domain>  $query
     * @return Builder<Domain>
     */
    public function scopePrimary($query): Builder
    {
        return $query->where('is_primary', true);
    }

    /**
     * Scope to get only alias domains.
     */
    /**
     * @param  Builder<Domain>  $query
     * @return Builder<Domain>
     */
    public function scopeAliases($query): Builder
    {
        return $query->where('is_primary', false);
    }

    /**
     * Readable name for the panel. Storage and DNS keep the punycode form.
     */
    public function getDisplayDomainAttribute(): string
    {
        return app(DomainNameService::class)->display((string) $this->domain);
    }
}
