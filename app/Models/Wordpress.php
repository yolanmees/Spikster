<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property-read Database|null $database
 */
class Wordpress extends Model
{
    use HasFactory;

    protected $fillable = [
        'path',
        'username',
        'password',
        'site_id',
        'database_id',
        'database_user_id',
    ];

    protected $hidden = [
        'password',
    ];

    protected $casts = [
        'site_id' => 'integer',
        'database_id' => 'integer',
        'database_user_id' => 'integer',
    ];

    public function site()
    {
        return $this->belongsTo(Site::class);
    }

    /** @return BelongsTo<Database, $this> */
    public function database(): BelongsTo
    {
        return $this->belongsTo(Database::class);
    }
}
