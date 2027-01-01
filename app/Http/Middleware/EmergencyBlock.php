<?php

namespace App\Http\Middleware;

use App\Services\EmergencyBlockService;
use App\Services\SiteBannerService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EmergencyBlock
{
    public function __construct(
        protected EmergencyBlockService $blocks,
        protected SiteBannerService $banners,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->blocks->isActive()) {
            $message = $this->banners->text() ?? 'Store temporarily unavailable.';

            return response()->json([
                'success' => false,
                'message' => $message,
            ], 503);
        }

        return $next($request);
    }
}
