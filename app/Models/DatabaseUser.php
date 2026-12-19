<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class DatabaseUser extends Model
{
    /** @use HasFactory<Factory> */
    use HasFactory;

    protected $fillable = [
        'username',
        'password',
        'site_id',
        'user_id',
        'external_database_server_id',
    ];

    protected $hidden = [
        'password',
    ];

    protected $casts = [
        'password' => 'encrypted',
    ];

    /** @return BelongsToMany<Database, $this> */
    public function databases()
    {
        return $this->belongsToMany(Database::class, 'database_user_links', 'database_user_id', 'database_id');
    }
}
