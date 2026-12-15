<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $user_id
 * @property string $query
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class StoreSearchHistory extends Model
{
    use HasUuids;

    protected $table = 'store_search_history';

    protected $fillable = [
        'user_id',
        'query',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Recent distinct searches for one user, newest first.
     *
     * @return list<string>
     */
    public static function recentFor(string $userId, int $limit = 8): array
    {
        return static::query()
            ->where('user_id', $userId)
            ->latest()
            ->limit(50)
            ->pluck('query')
            ->unique()
            ->take($limit)
            ->values()
            ->all();
    }
}
