<?php

namespace App\Services;

use App\Models\Site;
use App\Models\User;
use App\Models\UserSiteAccess;
use Illuminate\Support\Facades\DB;

/**
 * Moves a site from one customer to another by changing its full access grant.
 */
class SiteTransferService
{
    /**
     * Find the customer that currently owns the site.
     */
    public function ownerOf(Site $site): ?User
    {
        $grant = UserSiteAccess::query()
            ->where('site_id', $site->id)
            ->where('access_level', 'full')
            ->active()
            ->latest('granted_at')
            ->first();

        $owner = $grant?->user;

        return $owner instanceof User ? $owner : null;
    }

    /**
     * Give full access to a new customer and remove it from the old one.
     * Limited and read only grants for other users stay in place.
     */
    public function transfer(Site $site, User $newOwner, ?User $actor = null): ?User
    {
        if ($site->isPanel()) {
            throw new \InvalidArgumentException('The panel site cannot be moved.');
        }

        if (! $newOwner->hasRole('Customer')) {
            throw new \InvalidArgumentException('The new owner must be a customer.');
        }

        $previousOwner = $this->ownerOf($site);

        if ($previousOwner && $previousOwner->id === $newOwner->id) {
            throw new \InvalidArgumentException('This customer already owns the site.');
        }

        $grantedBy = $actor ? $actor->id : $newOwner->id;

        DB::transaction(function () use ($site, $newOwner, $grantedBy): void {
            UserSiteAccess::query()
                ->where('site_id', $site->id)
                ->where('access_level', 'full')
                ->delete();

            UserSiteAccess::create([
                'user_id' => $newOwner->id,
                'site_id' => $site->id,
                'access_level' => 'full',
                'granted_by' => $grantedBy,
                'granted_at' => now(),
            ]);
        });

        AuditService::log(
            eventType: 'site.transferred',
            auditable: $site,
            description: 'Site moved to customer '.$newOwner->email,
            oldValues: ['owner_id' => $previousOwner?->id, 'owner_email' => $previousOwner?->email],
            newValues: ['owner_id' => $newOwner->id, 'owner_email' => $newOwner->email],
        );

        return $previousOwner;
    }
}
