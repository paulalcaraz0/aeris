<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        if (! $request->user() || $request->user()->account_status !== 'active' || ! in_array($request->user()->role, $roles, true)) {
            return response()->json(['message' => 'You are not authorized for this action.'], 403);
        }

        return $next($request);
    }
}
