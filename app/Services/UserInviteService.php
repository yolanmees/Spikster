<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserInvite;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Invites a user by creating the account with an unusable random password
 * and a one time token. The token is shown once in the panel so an admin can
 * send it to the user over a channel they trust.
 */
class UserInviteService
{
    /** Invite links stay valid for one day. */
    public const HOURS_VALID = 24;

    public function invite(User $user, ?User $actor): UserInvite
    {
        return UserInvite::create([
            'user_id' => $user->id,
            'token' => Str::random(64),
            'expires_at' => now()->addHours(self::HOURS_VALID),
            'invited_by' => $actor?->id,
        ]);
    }

    /** Set the password once and burn the token. */
    public function accept(string $token, string $password): bool
    {
        $invite = UserInvite::where('token', $token)->first();

        if (! $invite || ! $invite->isValid()) {
            return false;
        }

        if (strlen($password) < 8) {
            return false;
        }

        if ($invite->user) {
            $invite->user->update([
                'password' => Hash::make($password),
                'email_verified_at' => now(),
            ]);
        }

        $invite->update(['used_at' => now()]);

        return true;
    }
}
