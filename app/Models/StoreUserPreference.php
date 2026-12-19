<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $user_id
 * @property int $per_page
 * @property string $view_mode
 * @property string $sort_mode
 * @property string $density
 * @property int $grid_columns
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class StoreUserPreference extends Model
{
    use HasUuids;

    protected $table = 'store_user_preferences';

    protected $fillable = [
        'user_id',
        'per_page',
        'view_mode',
        'sort_mode',
        'density',
        'grid_columns',
    ];

    protected $casts = [
        'per_page' => 'integer',
        'grid_columns' => 'integer',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return list<string>
     */
    public static function allowedSorts(): array
    {
        return ['name', 'downloads', 'rating', 'newest', 'updated'];
    }

    public static function sortFor(string $userId): string
    {
        $saved = static::query()->where('user_id', $userId)->value('sort_mode');

        return in_array($saved, static::allowedSorts(), true) ? $saved : 'name';
    }

    public static function rememberSort(string $userId, string $sort): void
    {
        if (! in_array($sort, static::allowedSorts(), true)) {
            return;
        }

        static::query()->updateOrCreate(
            ['user_id' => $userId],
            ['sort_mode' => $sort, 'per_page' => static::perPageFor($userId), 'view_mode' => static::viewModeFor($userId)],
        );
    }

    public static function perPageFor(string $userId): int
    {
        $saved = static::query()->where('user_id', $userId)->value('per_page');

        return in_array((int) $saved, [12, 24, 48], true) ? (int) $saved : 12;
    }

    public static function gridColumnsFor(string $userId): int
    {
        $saved = static::query()->where('user_id', $userId)->value('grid_columns');

        return in_array((int) $saved, [2, 3, 4], true) ? (int) $saved : 3;
    }

    public static function rememberGridColumns(string $userId, int $columns): void
    {
        if (! in_array($columns, [2, 3, 4], true)) {
            return;
        }

        static::query()->updateOrCreate(
            ['user_id' => $userId],
            ['grid_columns' => $columns, 'per_page' => static::perPageFor($userId), 'view_mode' => static::viewModeFor($userId), 'sort_mode' => static::sortFor($userId), 'density' => static::densityFor($userId)],
        );
    }

    public static function densityFor(string $userId): string
    {
        $saved = static::query()->where('user_id', $userId)->value('density');

        return in_array($saved, ['comfortable', 'compact'], true) ? $saved : 'comfortable';
    }

    public static function rememberDensity(string $userId, string $density): void
    {
        if (! in_array($density, ['comfortable', 'compact'], true)) {
            return;
        }

        static::query()->updateOrCreate(
            ['user_id' => $userId],
            ['density' => $density, 'per_page' => static::perPageFor($userId), 'view_mode' => static::viewModeFor($userId), 'sort_mode' => static::sortFor($userId)],
        );
    }

    public static function viewModeFor(string $userId): string
    {
        $saved = static::query()->where('user_id', $userId)->value('view_mode');

        return in_array($saved, ['grid', 'list'], true) ? $saved : 'grid';
    }

    public static function rememberViewMode(string $userId, string $viewMode): void
    {
        if (! in_array($viewMode, ['grid', 'list'], true)) {
            return;
        }

        static::query()->updateOrCreate(
            ['user_id' => $userId],
            ['view_mode' => $viewMode, 'per_page' => static::perPageFor($userId)],
        );
    }

    public static function rememberPerPage(string $userId, int $perPage): void
    {
        if (! in_array($perPage, [12, 24, 48], true)) {
            return;
        }

        static::query()->updateOrCreate(
            ['user_id' => $userId],
            ['per_page' => $perPage, 'view_mode' => static::viewModeFor($userId)],
        );
    }
}
