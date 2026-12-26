<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        if (! $response->headers->has('Referrer-Policy')) {
            $response->headers->set('Referrer-Policy', 'strict-origin');
        }
        if ($request->isSecure() && app()->environment('production', 'staging')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }
        if ($request->is('api', 'api/*', 'oauth/*', 'sanctum/*') && ! $request->routeIs('transport.public-photos.show')) {
            if (! $response->headers->hasCacheControlDirective('no-store')) {
                $response->headers->set('Cache-Control', 'private, no-store');
            }
        }

        return $response;
    }
}
