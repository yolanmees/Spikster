<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\UserLocaleService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetUserLocale
{
    public function __construct(protected UserLocaleService $locales) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        $this->locales->apply($user instanceof User ? $user : null);

        return $next($request);
    }
}
