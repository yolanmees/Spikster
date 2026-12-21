<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @deprecated Use App\Models\Database instead.
 *             Legacy model kept for backward compatibility.
 *             Will be removed in a future release.
 *
 * @property int $user_id
 * @property string $database_name
 */
class Userdatabase extends Model
{
    /** @use HasFactory<Factory> */
    use HasFactory;

    protected $fillable = [
        'mysqluser_id',
        'database_name',
        'server_id',
    ];

    protected $casts = [
        'mysqluser_id' => 'integer',
        'server_id' => 'integer',
    ];

    /** @return BelongsTo<Mysqluser, $this> */
    public function mysqluser(): BelongsTo
    {
        return $this->belongsTo(Mysqluser::class, 'mysqluser_id', 'id');
    }
}
