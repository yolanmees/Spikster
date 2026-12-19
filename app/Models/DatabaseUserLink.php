<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DatabaseUserLink extends Model
{
    /** @use HasFactory<Factory> */
    use HasFactory;

    protected $fillable = [
        'database_user_id',
        'database_id',
        'privileges',
    ];

    /** @return BelongsTo<DatabaseUser, $this> */
    public function databaseUser(): BelongsTo
    {
        return $this->belongsTo(DatabaseUser::class, 'database_user_id');
    }

    /** @return BelongsTo<Database, $this> */
    public function database(): BelongsTo
    {
        return $this->belongsTo(Database::class, 'database_id');
    }
}
