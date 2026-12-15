<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $package_name
 * @property string $display_name
 * @property string|null $slug
 * @property string|null $category
 * @property string|null $description
 * @property string|null $author
 * @property string|null $author_url
 * @property string|null $version
 * @property string|null $minimum_core_version
 * @property float $price
 * @property string $license_type
 * @property string|null $repository_url
 * @property string|null $documentation_url
 * @property string|null $demo_url
 * @property int $downloads
 * @property float $rating
 * @property int $rating_count
 * @property bool $is_verified
 * @property bool $is_featured
 * @property bool $is_active
 * @property array<int, string>|null $screenshots
 * @property array<int, string>|null $tags
 * @property array<string, mixed>|null $compatibility
 * @property Carbon|null $last_updated
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class ModuleMarketplace extends Model
{
    use HasUuids;

    protected $table = 'module_marketplace';

    protected $fillable = [
        'package_name',
        'display_name',
        'slug',
        'category',
        'description',
        'author',
        'author_url',
        'version',
        'minimum_core_version',
        'price',
        'license_type',
        'repository_url',
        'documentation_url',
        'demo_url',
        'downloads',
        'rating',
        'rating_count',
        'is_verified',
        'is_featured',
        'is_active',
        'screenshots',
        'tags',
        'compatibility',
        'last_updated',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'rating' => 'decimal:2',
        'downloads' => 'integer',
        'rating_count' => 'integer',
        'is_verified' => 'boolean',
        'is_featured' => 'boolean',
        'is_active' => 'boolean',
        'screenshots' => 'array',
        'tags' => 'array',
        'compatibility' => 'array',
        'last_updated' => 'datetime',
    ];

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class, 'package_name', 'alias');
    }

    public function isFree(): bool
    {
        return $this->price == 0 || $this->license_type === 'free' || $this->license_type === 'open-source';
    }

    public function isPaid(): bool
    {
        return $this->price > 0 && $this->license_type === 'paid';
    }

    public function isFreemium(): bool
    {
        return $this->license_type === 'freemium';
    }

    public function isCompatible(string $coreVersion): bool
    {
        if (! $this->minimum_core_version) {
            return true;
        }

        return version_compare($coreVersion, $this->minimum_core_version, '>=');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    public function scopeVerified($query)
    {
        return $query->where('is_verified', true);
    }

    public function scopeFree($query)
    {
        return $query->where('price', 0)->orWhere('license_type', 'free')->orWhere('license_type', 'open-source');
    }

    public function scopePaid($query)
    {
        return $query->where('price', '>', 0)->where('license_type', 'paid');
    }

    public function scopePopular($query)
    {
        return $query->orderBy('downloads', 'desc');
    }

    public function scopeTopRated($query)
    {
        return $query->orderBy('rating', 'desc');
    }

    public function scopeByTag($query, string $tag)
    {
        return $query->whereJsonContains('tags', $tag);
    }
}
