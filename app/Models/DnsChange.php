<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DnsChange extends Model
{
    protected $fillable = [
        'domain_id',
        'dns_record_id',
        'action',
        'before',
        'after',
    ];

    protected $casts = [
        'before' => 'array',
        'after' => 'array',
    ];

    /** @return BelongsTo<Domain, $this> */
    public function domain(): BelongsTo
    {
        return $this->belongsTo(Domain::class, 'domain_id', 'domain_id');
    }

    /** @return BelongsTo<DnsRecord, $this> */
    public function dnsRecord(): BelongsTo
    {
        return $this->belongsTo(DnsRecord::class, 'dns_record_id');
    }
}
