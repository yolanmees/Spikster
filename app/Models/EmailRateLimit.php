<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $site_id
 * @property string $scope
 * @property string $target
 * @property int|null $hourly_limit
 * @property int|null $daily_limit
 * @property int $warn_percent
 * @property bool $enabled
 * @property array<int, string>|null $alert_keys
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Site $site
 * @property-read Collection<int, EmailRateLimitEvent> $events
 */
class EmailRateLimit extends Model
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
        'scope',
        'target',
        'hourly_limit',
        'daily_limit',
        'warn_percent',
        'enabled',
        'alert_keys',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'hourly_limit' => 'integer',
        'daily_limit' => 'integer',
        'warn_percent' => 'integer',
        'enabled' => 'boolean',
        'alert_keys' => 'array',
    ];

    /**
     * Get the site that owns the limit.
     */
    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /**
     * Get the recorded sends for the limit.
     */
    /** @return HasMany<EmailRateLimitEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(EmailRateLimitEvent::class);
    }
}
