<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property string|null $timezone
 * @property string|null $locale
 * @property array<string, bool>|null $email_notification_preferences
 * @property array<string, mixed>|null $email_notification_templates
 */
class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * Roles are seeded for the web guard. Pin it here so role lookups keep
     * working when an API request makes sanctum the active default guard.
     */
    protected string $guard_name = 'web';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'timezone',
        'locale',
        'hosting_plan_id',
        'email_notification_preferences',
        'email_notification_templates',
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast to native types.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'email_notification_preferences' => 'array',
        'email_notification_templates' => 'array',
    ];

    /**
     * Get the user's 2FA settings.
     *
     * @return HasOne<User2FASetting, $this>
     */
    public function twoFactorSettings(): HasOne
    {
        return $this->hasOne(User2FASetting::class);
    }

    /**
     * @return BelongsTo<HostingPlan, $this>
     */
    public function hostingPlan(): BelongsTo
    {
        return $this->belongsTo(HostingPlan::class, 'hosting_plan_id');
    }

    /**
     * Get the user's backup codes.
     */
    public function backupCodes()
    {
        return $this->hasMany(BackupCode::class);
    }

    /**
     * Get the user's trusted devices.
     */
    public function trustedDevices()
    {
        return $this->hasMany(TrustedDevice::class);
    }

    /**
     * Get the user's 2FA audit logs.
     */
    public function twoFactorAuditLogs()
    {
        return $this->hasMany(TwoFactorAuditLog::class);
    }

    /**
     * Get the user's passkeys.
     *
     * @return HasMany<UserPasskey, $this>
     */
    public function passkeys()
    {
        return $this->hasMany(UserPasskey::class);
    }

    /**
     * Get the user's site access grants.
     */
    public function siteAccess()
    {
        return $this->hasMany(UserSiteAccess::class);
    }

    /**
     * Get sites the user has access to.
     */
    public function accessibleSites()
    {
        return $this->belongsToMany(Site::class, 'user_site_access')
            ->withPivot('access_level', 'granted_by', 'granted_at', 'expires_at')
            ->where(function ($query) {
                $query->whereNull('user_site_access.expires_at')
                    ->orWhere('user_site_access.expires_at', '>', now());
            });
    }

    /**
     * Get permission audit logs for this user.
     */
    public function permissionAuditLogs()
    {
        return $this->hasMany(PermissionAuditLog::class);
    }
}
