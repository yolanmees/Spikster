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

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Most searched queries in this panel, counted across local users.
     *
     * @return array<int, array{query: string, searches: int}>
     */
    public static function popular(int $limit = 5): array
    {
        return static::query()
            ->selectRaw('query, COUNT(*) as searches')
            ->groupBy('query')
            ->orderByDesc('searches')
            ->limit($limit)
            ->get()
            ->map(fn (self $row): array => [
                'query' => $row->query,
                'searches' => (int) $row->getAttribute('searches'),
            ])
            ->all();
    }

    /**
     * Recent distinct searches for one user, newest first.
     *
     * @return array<int, string>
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
