<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $email_rate_limit_id
 * @property Carbon $sent_at
 * @property-read EmailRateLimit $rateLimit
 */
class EmailRateLimitEvent extends Model
{
    /** @use HasFactory<Factory> */
    use HasFactory;

    /**
     * Indicates if the model should be timestamped.
     *
     * @var bool
     */
    public $timestamps = false;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'email_rate_limit_id',
        'sent_at',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'sent_at' => 'datetime',
    ];

    /**
     * Get the limit that recorded this send.
     */
    /** @return BelongsTo<EmailRateLimit, $this> */
    public function rateLimit(): BelongsTo
    {
        return $this->belongsTo(EmailRateLimit::class, 'email_rate_limit_id');
    }
}
