<?php

namespace App\Http\Controllers;

use App\Services\AuditService;
use App\Services\PasskeyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Throwable;

class PasskeyController extends Controller
{
    /**
     * List the passkeys of the authenticated user.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            abort(401);
        }

        return response()->json([
            'success' => true,
            'data' => $user->passkeys()->get()->map(fn ($passkey) => [
                'id' => $passkey->id,
                'name' => $passkey->name,
                'last_used_at' => $passkey->last_used_at?->toIso8601String(),
                'created_at' => $passkey->created_at?->toIso8601String(),
            ]),
        ]);
    }

    /**
     * Start registration with a fresh challenge.
     */
    public function registerOptions(Request $request, PasskeyService $service): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            abort(401);
        }

        return response()->json([
            'success' => true,
            'data' => $service->registrationOptions($user, app('session.store')),
        ]);
    }

    /**
     * Verify and store a new passkey.
     */
    public function register(Request $request, PasskeyService $service): JsonResponse
    {
        $data = $request->validate([
            'response' => 'required|array',
            'name' => 'nullable|string|max:80',
        ]);

        $user = $request->user();
        if (! $user) {
            abort(401);
        }

        try {
            $passkey = $service->register(
                $data['response'],
                $user,
                app('session.store'),
                (string) ($data['name'] ?? 'Passkey')
            );
            AuditService::log('passkey.registered', $passkey, 'Passkey registered: '.$passkey->name);

            return response()->json([
                'success' => true,
                'data' => ['id' => $passkey->id, 'name' => $passkey->name],
            ], 201);
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * Remove one passkey.
     */
    public function destroy(Request $request, int $passkeyId): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            abort(401);
        }
        $passkey = $user->passkeys()->findOrFail($passkeyId);
        AuditService::log('passkey.removed', $passkey, 'Passkey removed: '.$passkey->name);
        $passkey->delete();

        return response()->json(['success' => true]);
    }

    /**
     * Start login with a fresh challenge. Guest only, no token needed.
     */
    public function loginOptions(Request $request, PasskeyService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $service->loginOptions(app('session.store')),
        ]);
    }

    /**
     * Verify an assertion and create a session. Guest only.
     */
    public function login(Request $request, PasskeyService $service): JsonResponse
    {
        $data = $request->validate(['response' => 'required|array']);

        try {
            $user = $service->login($data['response'], app('session.store'));
        } catch (InvalidArgumentException $e) {
            AuditService::logFailedLogin('passkey');

            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (Throwable) {
            AuditService::logFailedLogin('passkey');

            return response()->json(['success' => false, 'message' => 'Passkey login failed.'], 422);
        }

        Auth::login($user);
        app('session.store')->regenerate();
        AuditService::logLogin($user->id);

        return response()->json(['success' => true, 'redirect' => url('/dashboard')]);
    }
}
