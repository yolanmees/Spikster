<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A named set of resource limits for customer accounts. No price and no term.
 *
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property int|null $max_sites
 * @property int|null $max_databases
 * @property int|null $max_mailboxes
 * @property int|null $max_disk_gb
 * @property bool $active
 */
class HostingPlan extends Model
{
    /** @use HasFactory<Factory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'description',
        'max_sites',
        'max_databases',
        'max_mailboxes',
        'max_disk_gb',
        'active',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'active' => 'boolean',
        'max_sites' => 'integer',
        'max_databases' => 'integer',
        'max_mailboxes' => 'integer',
        'max_disk_gb' => 'integer',
    ];

    /**
     * @return HasMany<User, $this>
     */
    public function customers(): HasMany
    {
        return $this->hasMany(User::class, 'hosting_plan_id');
    }
}
