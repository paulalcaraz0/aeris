<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class AdminDashboardAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = PersonalAccessToken::findToken($request->cookie('aeris_dashboard_token', ''));
        $user = $token?->tokenable;
        $expiration = config('sanctum.expiration');
        if (! $user || ($token->expires_at && $token->expires_at->isPast())
            || ($expiration && $token->created_at->lte(now()->subMinutes($expiration)))) {
            return redirect()->route('login');
        }
        abort_unless($user->isAdmin() && $user->account_status === 'active', 403, 'This dashboard is for administrators only.');

        return $next($request);
    }
}
