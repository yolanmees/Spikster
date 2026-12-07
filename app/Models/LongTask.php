<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One queued job that can take a while, such as creating a site.
 * The owner sees its status in the task list and can cancel it.
 */
class LongTask extends Model
{
    protected $fillable = [
        'user_id',
        'kind',
        'label',
        'status',
        'total',
        'done',
        'cancel_requested',
        'payload',
        'error_message',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'total' => 'integer',
        'done' => 'integer',
        'cancel_requested' => 'boolean',
        'payload' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
