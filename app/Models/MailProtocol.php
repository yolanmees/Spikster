<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MailProtocol extends Model
{
    protected $fillable = [
        'server_id',
        'imap',
        'pop3',
        'smtp',
    ];

    protected $casts = [
        'imap' => 'boolean',
        'pop3' => 'boolean',
        'smtp' => 'boolean',
    ];

    /** @return BelongsTo<Server, $this> */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }
}
