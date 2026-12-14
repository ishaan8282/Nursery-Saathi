<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->is_active || ! in_array($user->role->value, $roles, true)) {
            abort(403, 'You do not have access to this page.');
        }

        if ($user->isManager() && ! $user->nursery()->where('is_active', true)->exists()) {
            abort(403, 'This nursery account is inactive.');
        }

        return $next($request);
    }
}
