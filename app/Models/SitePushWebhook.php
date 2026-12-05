<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SitePushWebhook extends Model
{
    protected $table = 'site_push_webhooks';

    protected $fillable = [
        'site_id',
        'secret',
        'branch',
        'is_active',
        'last_commit',
        'last_push_at',
    ];

    protected $casts = [
        'secret' => 'encrypted',
        'is_active' => 'boolean',
        'last_push_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Site, $this>
     */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id', 'site_id');
    }
}
