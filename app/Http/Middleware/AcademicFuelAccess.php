<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\Guard;

class AcademicFuelAccess
{
    public function handle($request, Closure $next)
    {
        $request->headers->set('Accept', 'application/json');
        // Native Sanctum validity/expiration checks, without last_used_at UPDATE.
        $guard = new Guard(app('auth'), config('sanctum.expiration'), 'users', false);
        $user = $guard($request);
        if (! $user) {
            throw new AuthenticationException;
        }
        $request->setUserResolver(fn () => $user);
        Gate::forUser($user)->authorize('vehiculos-admin-access');

        return $next($request)->header('Cache-Control', 'private, no-store');
    }
}
