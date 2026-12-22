<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property string $frequency
 * @property int|null $hour
 * @property int|null $day_of_week
 * @property int|null $day_of_month
 * @property string|null $cron_expression
 * @property Carbon|null $next_run_at
 */
class BackupSchedule extends Model
{
    /** @use HasFactory<Factory> */
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'site_id',
        'name',
        'type',
        'frequency',
        'hour',
        'day_of_week',
        'day_of_month',
        'cron_expression',
        'storage_locations',
        'is_encrypted',
        'retention_count',
        'retention_days',
        'is_active',
        'last_run_at',
        'next_run_at',
    ];

    protected $casts = [
        'storage_locations' => 'array',
        'is_encrypted' => 'boolean',
        'is_active' => 'boolean',
        'last_run_at' => 'datetime',
        'next_run_at' => 'datetime',
    ];

    /**
     * Get the site that owns this schedule.
     *
     * @return BelongsTo<Site, $this>
     */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id', 'site_id');
    }

    /**
     * Get the backups created by this schedule.
     *
     * @return HasMany<Backup, $this>
     */
    public function backups(): HasMany
    {
        return $this->hasMany(Backup::class);
    }

    /**
     * Scope for active schedules.
     */
    /**
     * @param  Builder<BackupSchedule>  $query
     * @return Builder<BackupSchedule>
     */
    public function scopeActive($query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope for schedules that need to run.
     */
    /**
     * @param  Builder<BackupSchedule>  $query
     * @return Builder<BackupSchedule>
     */
    public function scopeDue($query): Builder
    {
        return $query->where('is_active', true)
            ->where('next_run_at', '<=', now());
    }

    /**
     * Calculate next run time based on frequency.
     */
    public function calculateNextRun(): void
    {
        $frequency = (string) $this->frequency;

        if ($frequency === 'daily') {
            $nextRun = now()->setHour((int) $this->hour)->setMinute(0)->setSecond(0)->addDay();
        } elseif ($frequency === 'weekly') {
            $nextRun = now()->setHour((int) $this->hour)->setMinute(0)->setSecond(0)
                ->next($this->day_of_week ?? 0);
        } elseif ($frequency === 'monthly') {
            $nextRun = now()->setHour((int) $this->hour)->setMinute(0)->setSecond(0)
                ->setDay($this->day_of_month ?? 1)->addMonth();
        } elseif ($frequency === 'custom') {
            $nextRun = $this->calculateFromCron();
        } else {
            $nextRun = now()->addDay();
        }

        $this->update(['next_run_at' => $nextRun]);
    }

    /**
     * Calculate next run from cron expression.
     */
    protected function calculateFromCron(): Carbon
    {
        // Simple cron parser - in production use a package like mtdowling/cron-expression
        // For now, default to daily
        return now()->addDay();
    }

    /**
     * Mark schedule as run.
     */
    public function markAsRun(): void
    {
        $this->update(['last_run_at' => now()]);
        $this->calculateNextRun();
    }

    /**
     * Get human-readable schedule description.
     */
    public function getScheduleDescription(): string
    {
        $frequency = (string) $this->frequency;

        if ($frequency === 'custom') {
            return "Custom: {$this->cron_expression}";
        }

        if ($frequency === 'daily') {
            return "Daily at {$this->hour}:00";
        }

        if ($frequency === 'weekly') {
            return 'Weekly on '.$this->getDayName()." at {$this->hour}:00";
        }

        if ($frequency === 'monthly') {
            return "Monthly on day {$this->day_of_month} at {$this->hour}:00";
        }

        return 'Unknown frequency';
    }

    /**
     * Get day name from day_of_week.
     */
    protected function getDayName(): string
    {
        $days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

        return $days[$this->day_of_week ?? 0] ?? 'Unknown';
    }

    /**
     * Get retention policy description.
     */
    public function getRetentionDescription(): string
    {
        if ($this->retention_days) {
            return "Keep backups for {$this->retention_days} days";
        }

        return "Keep last {$this->retention_count} backups";
    }
}
