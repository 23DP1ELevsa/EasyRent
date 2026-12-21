<?php

namespace App\Http\Middleware;

use App\Identity\IdentityVerification;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireIdentity
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $user = $request->user();
        if (IdentityVerification::demoEnabled() && $user->loma === $role && ! IdentityVerification::verified($user)) {
            return response()->json(['code' => 'identity_required', 'message' => __('app.identityRequired')], 403);
        }

        return $next($request);
    }
}
