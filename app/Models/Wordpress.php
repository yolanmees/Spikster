<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property-read Database|null $database
 * @property-read Site|null $site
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
        'database_id' => 'integer',
        'database_user_id' => 'integer',
    ];

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id', 'site_id');
    }

    /** @return BelongsTo<Database, $this> */
    public function database(): BelongsTo
    {
        return $this->belongsTo(Database::class);
    }
}
