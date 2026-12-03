<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\UserTimezoneService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetUserTimezone
{
    public function __construct(protected UserTimezoneService $timezones) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        $this->timezones->apply($user instanceof User ? $user : null);

        return $next($request);
    }
}
