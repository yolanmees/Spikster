<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserInvite;
use App\Services\UserInviteService;
use Illuminate\Http\Request;

class InviteController extends Controller
{
    public function show(string $token)
    {
        $invite = UserInvite::where('token', $token)->first();

        if (! $invite || ! $invite->isValid()) {
            abort(404);
        }

        /** @var User $user */
        $user = $invite->user;

        return view('invite.show', [
            'token' => $token,
            'email' => $user->email,
        ]);
    }

    public function accept(Request $request, string $token, UserInviteService $invites)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'password' => 'required|string|min:8|confirmed',
        ]);

        if (! $invites->accept($token, $validated['password'])) {
            return redirect()->back()->with('error', 'This invite link is no longer valid.');
        }

        $invite = UserInvite::where('token', $token)->firstOrFail();
        $invite->user->update(['name' => $validated['name']]);

        return redirect()->route('login')->with('status', 'Your account is ready. Sign in with your new password.');
    }
}
