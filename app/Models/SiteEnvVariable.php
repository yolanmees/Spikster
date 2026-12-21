<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $site_id
 * @property string $key
 * @property string $value
 * @property bool $secret
 */
class SiteEnvVariable extends Model
{
    /** @use HasFactory<Factory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'site_id',
        'key',
        'value',
        'secret',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'value' => 'encrypted',
        'secret' => 'boolean',
    ];

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }
}
