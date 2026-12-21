<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModuleHook extends Model
{
    use HasUuids;

    protected $fillable = [
        'module_id',
        'hook_name',
        'hook_type',
        'callback_class',
        'callback_method',
        'priority',
        'accepted_args',
        'is_active',
        'description',
    ];

    protected $casts = [
        'priority' => 'integer',
        'accepted_args' => 'integer',
        'is_active' => 'boolean',
    ];

    /** @return BelongsTo<Module, $this> */
    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    public function execute(mixed ...$args): mixed
    {
        if (! $this->is_active) {
            return $this->hook_type === 'filter' ? ($args[0] ?? null) : null;
        }

        $class = $this->callback_class;
        $method = $this->callback_method;

        if (! class_exists($class) || ! method_exists($class, $method)) {
            return $this->hook_type === 'filter' ? ($args[0] ?? null) : null;
        }

        $instance = app($class);
        $result = $instance->$method(...array_slice($args, 0, $this->accepted_args));

        return $result;
    }

    /**
     * @param  Builder<ModuleHook>  $query
     * @return Builder<ModuleHook>
     */
    public function scopeActive($query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @param  Builder<ModuleHook>  $query
     * @return Builder<ModuleHook>
     */
    public function scopeByHook($query, string $hookName): Builder
    {
        return $query->where('hook_name', $hookName);
    }

    /**
     * @param  Builder<ModuleHook>  $query
     * @return Builder<ModuleHook>
     */
    public function scopeActions($query): Builder
    {
        return $query->where('hook_type', 'action');
    }

    /**
     * @param  Builder<ModuleHook>  $query
     * @return Builder<ModuleHook>
     */
    public function scopeFilters($query): Builder
    {
        return $query->where('hook_type', 'filter');
    }

    /**
     * @param  Builder<ModuleHook>  $query
     * @return Builder<ModuleHook>
     */
    public function scopeOrdered($query): Builder
    {
        return $query->orderBy('priority')->orderBy('id');
    }
}
