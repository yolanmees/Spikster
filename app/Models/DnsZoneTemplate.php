<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A reusable snapshot of DNS records from a zone.
 *
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property mixed $records
 * @property int|null $default_ttl
 */
class DnsZoneTemplate extends Model
{
    /** @use HasFactory<Factory> */
    use HasFactory;

    protected $table = 'dns_zone_templates';

    protected $fillable = [
        'name',
        'description',
        'records',
        'default_ttl',
    ];

    protected $casts = [
        'records' => 'array',
        'default_ttl' => 'integer',
    ];
}
