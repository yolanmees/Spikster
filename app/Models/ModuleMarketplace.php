<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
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

    /** @return BelongsTo<Module, $this> */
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

    /** @param Builder<ModuleMarketplace> $query
     * @return Builder<ModuleMarketplace> */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** @param Builder<ModuleMarketplace> $query
     * @return Builder<ModuleMarketplace> */
    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }

    /** @param Builder<ModuleMarketplace> $query
     * @return Builder<ModuleMarketplace> */
    public function scopeVerified(Builder $query): Builder
    {
        return $query->where('is_verified', true);
    }

    /** @param Builder<ModuleMarketplace> $query
     * @return Builder<ModuleMarketplace> */
    public function scopeFree(Builder $query): Builder
    {
        return $query->where('price', 0)->orWhere('license_type', 'free')->orWhere('license_type', 'open-source');
    }

    /** @param Builder<ModuleMarketplace> $query
     * @return Builder<ModuleMarketplace> */
    public function scopePaid(Builder $query): Builder
    {
        return $query->where('price', '>', 0)->where('license_type', 'paid');
    }

    /** @param Builder<ModuleMarketplace> $query
     * @return Builder<ModuleMarketplace> */
    public function scopePopular(Builder $query): Builder
    {
        return $query->orderBy('downloads', 'desc');
    }

    /** @param Builder<ModuleMarketplace> $query
     * @return Builder<ModuleMarketplace> */
    public function scopeTopRated(Builder $query): Builder
    {
        return $query->orderBy('rating', 'desc');
    }

    /** @param Builder<ModuleMarketplace> $query
     * @return Builder<ModuleMarketplace> */
    public function scopeByTag(Builder $query, string $tag): Builder
    {
        return $query->whereJsonContains('tags', $tag);
    }
}
