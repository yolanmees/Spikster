<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $term
 * @property string $synonym
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class StoreSearchSynonym extends Model
{
    use HasUuids;

    protected $table = 'store_search_synonyms';

    protected $fillable = [
        'term',
        'synonym',
    ];

    /**
     * Synonyms stored for one search term, in lowercase.
     *
     * @return array<int, string>
     */
    public static function forTerm(string $term): array
    {
        return static::query()
            ->where('term', strtolower(trim($term)))
            ->orderBy('synonym')
            ->pluck('synonym')
            ->map(fn ($value): string => (string) $value)
            ->values()
            ->all();
    }
}
