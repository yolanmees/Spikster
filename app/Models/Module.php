<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $name
 * @property string $alias
 * @property string|null $description
 * @property string|null $version
 * @property string|null $author
 * @property string|null $category
 * @property string|null $icon
 * @property string|null $color
 * @property int $priority
 * @property bool $is_active
 * @property bool $is_core
 * @property bool $is_installed
 * @property Carbon|null $installed_at
 * @property int|null $installed_by
 * @property array<string, mixed>|null $metadata
 * @property string|null $health_status
 * @property array<string, mixed>|null $health_data
 * @property Carbon|null $last_checked_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Collection<int, ModuleSetting> $settings
 * @property-read Collection<int, ModuleDependency> $dependencies
 * @property-read Collection<int, ModuleMenuItem> $menuItems
 * @property-read Collection<int, ModuleWidget> $widgets
 * @property-read Collection<int, ModuleHook> $hooks
 * @property-read Collection<int, ModulePermission> $permissions
 */
class Module extends Model
{
    use HasUuids;

    protected $fillable = [
        'name',
        'alias',
        'description',
        'version',
        'author',
        'category',
        'icon',
        'color',
        'priority',
        'is_active',
        'is_core',
        'is_installed',
        'installed_at',
        'installed_by',
        'metadata',
        'health_status',
        'health_data',
        'last_checked_at',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_core' => 'boolean',
        'is_installed' => 'boolean',
        'installed_at' => 'datetime',
        'metadata' => 'array',
        'health_data' => 'array',
        'last_checked_at' => 'datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function installedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'installed_by');
    }

    /** @return HasMany<ModuleSetting, $this> */
    public function settings(): HasMany
    {
        return $this->hasMany(ModuleSetting::class);
    }

    /** @return HasMany<ModuleDependency, $this> */
    public function dependencies(): HasMany
    {
        return $this->hasMany(ModuleDependency::class);
    }

    /** @return HasMany<ModuleDependency, $this> */
    public function dependents(): HasMany
    {
        return $this->hasMany(ModuleDependency::class, 'required_module_id');
    }

    /** @return HasMany<ModuleMenuItem, $this> */
    public function menuItems(): HasMany
    {
        return $this->hasMany(ModuleMenuItem::class);
    }

    /** @return HasMany<ModuleWidget, $this> */
    public function widgets(): HasMany
    {
        return $this->hasMany(ModuleWidget::class);
    }

    /** @return HasMany<ModuleHook, $this> */
    public function hooks(): HasMany
    {
        return $this->hasMany(ModuleHook::class);
    }

    /** @return HasMany<ModulePermission, $this> */
    public function permissions(): HasMany
    {
        return $this->hasMany(ModulePermission::class);
    }

    /** @return HasOne<ModuleMarketplace, $this> */
    public function marketplace(): HasOne
    {
        return $this->hasOne(ModuleMarketplace::class, 'package_name', 'alias');
    }

    public function isHealthy(): bool
    {
        return $this->health_status === 'healthy';
    }

    public function hasWarnings(): bool
    {
        return $this->health_status === 'warning';
    }

    public function hasErrors(): bool
    {
        return $this->health_status === 'error';
    }

    public function canBeDisabled(): bool
    {
        if ($this->is_core) {
            return false;
        }

        // Check if other active modules depend on this one
        return ! $this->dependents()->whereHas('module', function ($query) {
            $query->where('is_active', true);
        })->exists();
    }

    /**
     * @param  mixed  $default
     */
    public function getSetting(string $key, $default = null): mixed
    {
        $setting = $this->settings()->where('setting_key', $key)->first();

        if (! $setting) {
            return $default;
        }

        return match ($setting->setting_type) {
            'boolean' => (bool) $setting->setting_value,
            'integer' => (int) $setting->setting_value,
            'float' => (float) $setting->setting_value,
            'json', 'array' => json_decode((string) $setting->setting_value, true),
            default => $setting->setting_value,
        };
    }

    /**
     * @param  mixed  $value
     */
    public function setSetting(string $key, $value, string $type = 'string', bool $isEncrypted = false): void
    {
        $settingValue = match ($type) {
            'json', 'array' => json_encode($value),
            'boolean' => $value ? '1' : '0',
            default => (string) $value,
        };

        if ($isEncrypted) {
            $settingValue = encrypt($settingValue);
        }

        $this->settings()->updateOrCreate(
            ['setting_key' => $key],
            [
                'setting_value' => $settingValue,
                'setting_type' => $type,
                'is_encrypted' => $isEncrypted,
            ]
        );
    }

    /**
     * @param  Builder<Module>  $query
     * @return Builder<Module>
     */
    public function scopeActive($query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @param  Builder<Module>  $query
     * @return Builder<Module>
     */
    public function scopeInstalled($query): Builder
    {
        return $query->where('is_installed', true);
    }

    /**
     * @param  Builder<Module>  $query
     * @return Builder<Module>
     */
    public function scopeByCategory($query, string $category): Builder
    {
        return $query->where('category', $category);
    }

    /**
     * @param  Builder<Module>  $query
     * @return Builder<Module>
     */
    public function scopeOrdered($query): Builder
    {
        return $query->orderBy('priority')->orderBy('name');
    }

    /**
     * Check if this module version is compatible with a given panel version.
     * Uses semver constraints stored in metadata.panel_version_constraint.
     */
    public function isCompatibleWith(string $panelVersion): bool
    {
        $constraint = $this->metadata['panel_version_constraint'] ?? '^'.$this->version;

        return version_compare($panelVersion, ltrim($constraint, '^'), '>=');
    }

    /**
     * Get the compatible panel version range for this module.
     */
    public function getCompatibilityRangeAttribute(): string
    {
        return $this->metadata['panel_version_constraint'] ?? "^{$this->version}";
    }

    /**
     * Scope to modules compatible with a given panel version.
     */
    /**
     * @param  Builder<Module>  $query
     * @return Builder<Module>
     */
    public function scopeCompatibleWith($query, string $panelVersion): Builder
    {
        return $query->where(function ($q) {
            // Modules without a constraint are assumed compatible
            $q->whereNull('metadata->panel_version_constraint')
                ->orWhereRaw("JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.panel_version_constraint')) IS NULL");
        });
    }
}
