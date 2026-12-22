<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $module_id
 * @property string $setting_key
 * @property string|null $setting_value
 * @property string $setting_type
 * @property bool $is_encrypted
 * @property bool $is_visible
 * @property string|null $group_name
 * @property int $order_index
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class ModuleSetting extends Model
{
    use HasUuids;

    protected $fillable = [
        'module_id',
        'setting_key',
        'setting_value',
        'setting_type',
        'is_encrypted',
        'is_visible',
        'group_name',
        'order_index',
    ];

    protected $casts = [
        'is_encrypted' => 'boolean',
        'is_visible' => 'boolean',
        'order_index' => 'integer',
    ];

    /** @return BelongsTo<Module, $this> */
    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    public function getValue(): mixed
    {
        $value = $this->setting_value;

        if ($this->is_encrypted) {
            $value = decrypt((string) $value);
        }

        return match ($this->setting_type) {
            'boolean' => (bool) $value,
            'integer' => (int) $value,
            'float' => (float) $value,
            'json', 'array' => json_decode($value, true),
            default => $value,
        };
    }

    /**
     * @param  Builder<ModuleSetting>  $query
     * @return Builder<ModuleSetting>
     */
    public function scopeByGroup($query, string $group): Builder
    {
        return $query->where('group_name', $group);
    }

    /**
     * @param  Builder<ModuleSetting>  $query
     * @return Builder<ModuleSetting>
     */
    public function scopeVisible($query): Builder
    {
        return $query->where('is_visible', true);
    }

    /**
     * @param  Builder<ModuleSetting>  $query
     * @return Builder<ModuleSetting>
     */
    public function scopeOrdered($query): Builder
    {
        return $query->orderBy('order_index')->orderBy('setting_key');
    }
}
