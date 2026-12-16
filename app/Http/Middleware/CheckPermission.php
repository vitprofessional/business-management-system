<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route-level permission check.
 * Usage: ->middleware('perm:bank.manage') or 'perm:bank.manage|bank.accounts' (any of).
 * superAdmin always passes (see User::hasPermission).
 */
class CheckPermission
{
    public function handle(Request $request, Closure $next, string $permissions): Response
    {
        $user = $request->user();
        if (!$user) {
            return redirect()->route('login');
        }

        foreach (explode('|', $permissions) as $perm) {
            if ($user->hasPermission(trim($perm))) {
                return $next($request);
            }
        }

        abort(403, 'You do not have permission to open this page.');
    }
}
