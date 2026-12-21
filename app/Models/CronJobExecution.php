<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * CronJobExecution Model
 *
 * @property int $id
 * @property int $cron_job_id
 * @property Carbon $started_at
 * @property Carbon|null $finished_at
 * @property int|null $duration
 * @property string $status
 * @property int|null $exit_code
 * @property string|null $output
 * @property string|null $error_output
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class CronJobExecution extends Model
{
    /** @use HasFactory<Factory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'cron_job_id',
        'started_at',
        'finished_at',
        'duration',
        'status',
        'exit_code',
        'output',
        'error_output',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'duration' => 'integer',
        'exit_code' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get the cron job that owns the execution.
     *
     * @return BelongsTo<CronJob, $this>
     */
    public function cronJob(): BelongsTo
    {
        return $this->belongsTo(CronJob::class);
    }

    /**
     * Check if execution was successful.
     */
    public function isSuccessful(): bool
    {
        return $this->status === 'success';
    }

    /**
     * Check if execution failed.
     */
    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }

    /**
     * Check if execution is still running.
     */
    public function isRunning(): bool
    {
        return $this->status === 'running';
    }

    /**
     * Check if execution timed out.
     */
    public function isTimeout(): bool
    {
        return $this->status === 'timeout';
    }

    /**
     * Get human-readable duration.
     */
    public function getFormattedDurationAttribute(): string
    {
        if (! $this->duration) {
            return 'N/A';
        }

        if ($this->duration < 60) {
            return $this->duration.'s';
        }

        $minutes = floor($this->duration / 60);
        $seconds = $this->duration % 60;

        return "{$minutes}m {$seconds}s";
    }

    /**
     * Scope a query to only include successful executions.
     */
    /**
     * @param  Builder<CronJobExecution>  $query
     * @return Builder<CronJobExecution>
     */
    public function scopeSuccessful($query): Builder
    {
        return $query->where('status', 'success');
    }

    /**
     * Scope a query to only include failed executions.
     */
    /**
     * @param  Builder<CronJobExecution>  $query
     * @return Builder<CronJobExecution>
     */
    public function scopeFailed($query): Builder
    {
        return $query->where('status', 'failed');
    }

    /**
     * Scope a query to only include running executions.
     */
    /**
     * @param  Builder<CronJobExecution>  $query
     * @return Builder<CronJobExecution>
     */
    public function scopeRunning($query): Builder
    {
        return $query->where('status', 'running');
    }

    /**
     * Scope a query to only include recent executions.
     */
    /**
     * @param  Builder<CronJobExecution>  $query
     * @return Builder<CronJobExecution>
     */
    public function scopeRecent($query, int $days = 7): Builder
    {
        return $query->where('started_at', '>=', now()->subDays($days));
    }
}
