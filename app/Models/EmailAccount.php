<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

/**
 * @property int $id
 * @property int $site_id
 * @property string $email
 * @property string $password
 * @property int $quota_mb
 * @property bool $spam_filter
 * @property float $spam_score
 * @property bool $antivirus
 * @property bool $active
 * @property Carbon|null $last_login_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class EmailAccount extends Model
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
        'email',
        'password',
        'quota_mb',
        'spam_filter',
        'spam_score',
        'antivirus',
        'active',
        'last_login_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'spam_filter' => 'boolean',
        'spam_score' => 'decimal:1',
        'antivirus' => 'boolean',
        'active' => 'boolean',
        'last_login_at' => 'datetime',
    ];

    /**
     * Get the site that owns the email account.
     *
     * @return BelongsTo<Site, $this>
     */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /**
     * Get the aliases for the email account.
     *
     * @return HasMany<EmailAlias, $this>
     */
    public function aliases(): HasMany
    {
        return $this->hasMany(EmailAlias::class);
    }

    /**
     * Get the autoresponder for the email account.
     *
     * @return HasOne<EmailAutoresponder, $this>
     */
    public function autoresponder(): HasOne
    {
        return $this->hasOne(EmailAutoresponder::class);
    }

    /**
     * Get the quota usage for the email account.
     *
     * @return HasOne<EmailQuotaUsage, $this>
     */
    public function quotaUsage(): HasOne
    {
        return $this->hasOne(EmailQuotaUsage::class)->latestOfMany('checked_at');
    }

    /**
     * Get the email username (part before @).
     */
    public function getUsernameAttribute(): string
    {
        return explode('@', $this->email)[0];
    }

    /**
     * Get the email domain (part after @).
     */
    public function getDomainAttribute(): string
    {
        return explode('@', $this->email)[1];
    }

    /**
     * Set the password attribute (auto-hash).
     */
    public function setPasswordAttribute(string $value): void
    {
        $this->attributes['password'] = Hash::make($value);
    }

    /**
     * Check if quota is exceeded.
     */
    public function isQuotaExceeded(): bool
    {
        if ($this->quota_mb === 0) {
            return false; // Unlimited quota
        }

        $usage = $this->quotaUsage;

        return $usage && $usage->used_mb >= $this->quota_mb;
    }

    /**
     * Get quota usage percentage.
     */
    public function getQuotaPercentage(): float
    {
        if ($this->quota_mb === 0) {
            return 0; // Unlimited
        }

        $usage = $this->quotaUsage;
        if (! $usage) {
            return 0;
        }

        return round(($usage->used_mb / $this->quota_mb) * 100, 2);
    }

    /**
     * Scope a query to only include active accounts.
     */
    /**
     * @param  Builder<EmailAccount>  $query
     * @return Builder<EmailAccount>
     */
    public function scopeActive($query): Builder
    {
        return $query->where('active', true);
    }

    /**
     * Scope a query to filter by domain.
     */
    /**
     * @param  Builder<EmailAccount>  $query
     * @return Builder<EmailAccount>
     */
    public function scopeByDomain($query, string $domain): Builder
    {
        return $query->where('email', 'like', "%@{$domain}");
    }
}
