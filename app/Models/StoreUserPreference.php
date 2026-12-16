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
    ];

    protected $casts = [
        'per_page' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function perPageFor(string $userId): int
    {
        $saved = static::query()->where('user_id', $userId)->value('per_page');

        return in_array((int) $saved, [12, 24, 48], true) ? (int) $saved : 12;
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
