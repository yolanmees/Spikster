<?php

namespace App\Http\Controllers;

use App\Services\AuditService;
use App\Services\SsoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Throwable;

class SsoController extends Controller
{
    public function redirect(string $provider, SsoService $sso): RedirectResponse
    {
        abort_unless($sso->isEnabled(), 404);
        abort_unless(in_array($provider, $sso->getRegisteredProviders(), true), 404);

        $state = Str::random(40);
        $nonce = Str::random(40);
        $verifier = Str::random(64);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        $request = request();
        $request->session()->put('sso.state', $state);
        $request->session()->put('sso.nonce', $nonce);
        $request->session()->put('sso.verifier', $verifier);
        $request->session()->put('sso.provider', $provider);

        return redirect()->away($sso->getAuthorizationUrl($provider, $state, $nonce, $challenge));
    }

    public function callback(Request $request, string $provider, SsoService $sso): RedirectResponse
    {
        $state = (string) $request->query('state', '');
        $expectedState = (string) $request->session()->pull('sso.state', '');
        $expectedProvider = (string) $request->session()->pull('sso.provider', '');

        if ($expectedState === '' || $expectedProvider !== $provider || ! hash_equals($expectedState, $state)) {
            AuditService::logFailedLogin('sso:'.$provider);

            return redirect()->route('login')->with('error', 'Single sign on failed. Please try again.');
        }

        $nonce = (string) $request->session()->pull('sso.nonce', '');
        $verifier = (string) $request->session()->pull('sso.verifier', '');

        try {
            $user = $sso->handleCallback($provider, (string) $request->query('code', ''), $nonce, $verifier);
        } catch (Throwable) {
            AuditService::logFailedLogin('sso:'.$provider);

            return redirect()->route('login')->with('error', 'Single sign on failed. Please try again.');
        }

        Auth::login($user);
        $request->session()->regenerate();
        AuditService::logLogin($user->id);

        return redirect()->intended('/');
    }
}
