<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailDkimKey extends Model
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
        'domain',
        'selector',
        'private_key',
        'public_key',
        'active',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'private_key',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'active' => 'boolean',
    ];

    /**
     * Get the site that owns the DKIM key.
     */
    /**
     * @return BelongsTo<Site, $this>
     */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /**
     * Get the DNS record name for DKIM.
     */
    public function getDnsRecordNameAttribute(): string
    {
        return "{$this->selector}._domainkey.{$this->domain}";
    }

    /**
     * Get the formatted DNS TXT record value.
     */
    public function getDnsRecordValueAttribute(): string
    {
        return "v=DKIM1; k=rsa; p={$this->public_key}";
    }

    /**
     * Scope a query to only include active keys.
     *
     * @param  Builder<EmailDkimKey>  $query
     * @return Builder<EmailDkimKey>
     */
    public function scopeActive($query): Builder
    {
        return $query->where('active', true);
    }
}
