<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property-read Database|null $database
 * @property-read Site|null $site
 * @property-read Wordpress|null $stagingSource
 */
class Wordpress extends Model
{
    /** @use HasFactory<Factory> */
    use HasFactory;

    protected $fillable = [
        'path',
        'username',
        'password',
        'site_id',
        'database_id',
        'database_user_id',
        'staging_domain',
        'staging_of',
    ];

    protected $hidden = [
        'password',
    ];

    protected $casts = [
        'database_id' => 'integer',
        'database_user_id' => 'integer',
        'staging_of' => 'integer',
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

    /** @return BelongsTo<Wordpress, $this> */
    public function stagingSource(): BelongsTo
    {
        return $this->belongsTo(Wordpress::class, 'staging_of');
    }

    /** @return HasMany<Wordpress, $this> */
    public function stagingCopies(): HasMany
    {
        return $this->hasMany(Wordpress::class, 'staging_of');
    }
}
