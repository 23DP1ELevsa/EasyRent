<?php

namespace App\Http\Middleware;

use App\Identity\IdentityVerification;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireIdentity
{
    public function handle(Request $request, Closure $next, string $role, string $operation = 'start'): Response
    {
        $user = $request->user();
        if ($user->loma !== $role) {
            return $next($request);
        }

        $demo = IdentityVerification::demoEnabled();
        if ($demo && $operation === 'start' && ! IdentityVerification::verified($user)) {
            return response()->json(['code' => 'identity_required', 'message' => __('app.identityRequired')], 403);
        }
        if (! $demo && IdentityVerification::hasDemoOnlyVerification($user)) {
            return response()->json(['code' => 'demo_identity_only', 'message' => __('app.demoIdentityOnly')], 403);
        }

        return $next($request);
    }
}
