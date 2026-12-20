<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int|null $ttl
 * @property int|null $priority
 */
class DnsRecord extends Model
{
    /** @use HasFactory<Factory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'domain_id',
        'site_id',
        'ttl',
        'zone',
        'type',
        'value',
        'priority',
    ];

    protected $casts = [
        'ttl' => 'integer',
        'priority' => 'integer',
    ];

    /**
     * Get the domain that owns the DNS record.
     */
    /** @return BelongsTo<Domain, $this> */
    public function domain(): BelongsTo
    {
        return $this->belongsTo(Domain::class, 'domain_id', 'domain_id');
    }

    /**
     * Get the site that owns the DNS record (for backward compatibility).
     */
    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id', 'site_id');
    }
}
