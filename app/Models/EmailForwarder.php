<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailForwarder extends Model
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
        'source',
        'destination',
        'keep_copy',
        'active',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'keep_copy' => 'boolean',
        'active' => 'boolean',
    ];

    /**
     * Get the site that owns the forwarder.
     *
     * @return BelongsTo<Site, $this>
     */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /**
     * Check if this is a catch-all forwarder.
     */
    public function isCatchAll(): bool
    {
        return str_starts_with($this->source, '@');
    }

    /**
     * Get destination emails as array.
     */
    /** @return list<string> */
    public function getDestinationsAttribute(): array
    {
        return array_map('trim', explode(',', $this->destination));
    }

    /**
     * Set destination emails from array.
     */
    /** @param list<string> $emails */
    public function setDestinationsAttribute(array $emails): void
    {
        $this->attributes['destination'] = implode(',', $emails);
    }

    /**
     * Scope a query to only include active forwarders.
     */
    /**
     * @param  Builder<EmailForwarder>  $query
     * @return Builder<EmailForwarder>
     */
    public function scopeActive($query): Builder
    {
        return $query->where('active', true);
    }

    /**
     * Scope a query to only include catch-all forwarders.
     */
    /**
     * @param  Builder<EmailForwarder>  $query
     * @return Builder<EmailForwarder>
     */
    public function scopeCatchAll($query): Builder
    {
        return $query->where('source', 'like', '@%');
    }
}
