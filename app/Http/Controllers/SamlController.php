<?php

namespace App\Http\Controllers;

use App\Services\AuditService;
use App\Services\SamlService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Throwable;

class SamlController extends Controller
{
    public function login(SamlService $saml): RedirectResponse
    {
        abort_unless($saml->isEnabled(), 404);

        try {
            return redirect()->away($saml->loginUrl());
        } catch (Throwable) {
            AuditService::logFailedLogin('saml');

            return redirect()->route('login')->with('error', 'Single sign on failed. Please try again.');
        }
    }

    public function acs(Request $request, SamlService $saml): RedirectResponse
    {
        abort_unless($saml->isEnabled(), 404);

        try {
            $user = $saml->handleResponse($request);
        } catch (Throwable) {
            AuditService::logFailedLogin('saml');

            return redirect()->route('login')->with('error', 'Single sign on failed. Please try again.');
        }

        Auth::login($user);
        $request->session()->regenerate();
        AuditService::logLogin($user->id);

        return redirect()->intended('/');
    }
}
