<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\UserThemeService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetUserTheme
{
    public function __construct(protected UserThemeService $themes) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $user = $request->user();

        if ($user instanceof User) {
            $theme = $this->themes->forUser($user);

            if ($theme !== UserThemeService::DEFAULT_THEME) {
                $response->headers->setCookie(cookie('theme', $theme, 525600, '/', null, false, false, false, 'Lax'));
            }
        }

        return $response;
    }
}
