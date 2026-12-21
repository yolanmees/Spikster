<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property-read Collection<int, DatabaseUser> $users
 */
class Database extends Model
{
    /** @use HasFactory<Factory> */
    use HasFactory;

    protected $fillable = [
        'site_id',
        'user_id',
        'database_name',
        'external_database_server_id',
    ];

    /** @return BelongsToMany<DatabaseUser, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(DatabaseUser::class, 'database_user_links', 'database_id', 'database_user_id')
            ->withPivot(['id', 'privileges']);
    }
}
