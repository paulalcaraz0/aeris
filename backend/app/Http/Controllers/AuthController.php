<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'username' => ['sometimes', 'required', 'string', 'max:255', 'unique:users,username'],
            'first_name' => ['sometimes', 'required', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['sometimes', 'required', 'string', 'max:255'],
            'account_type' => ['sometimes', 'required', 'in:student,employee'],
        ]);
        $data['password'] = Hash::make($data['password']);
        $data['role'] = 'user';
        $user = User::create($data);

        return response()->json(['user' => $user, 'token' => $user->createToken('api', ['*'], now()->addMinutes(config('deployment.token_minutes')))->plainTextToken], 201)->withoutCookie('aeris_dashboard_token', '/dashboard');
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $key = 'signin:'.hash('sha256', Str::lower($data['email']).'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);

            return response()->json(['message' => "Too many attempts. Try again in {$seconds} seconds.", 'errors' => ['password' => ["Too many attempts. Try again in {$seconds} seconds."]]], 429)->header('Retry-After', $seconds);
        }
        $user = User::where('email', $data['email'])->first();
        if (! $user) {
            RateLimiter::hit($key, 60);
            $message = "We couldn't find an account with that email. Check the spelling or sign up.";

            return response()->json(['message' => $message, 'errors' => ['email' => [$message]]], 422);
        }
        if (! Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($key, 60);
            $remaining = RateLimiter::remaining($key, 5);
            $message = $remaining > 0
                ? "That password doesn't match. You have {$remaining} ".($remaining === 1 ? 'attempt' : 'attempts').' remaining.'
                : 'Too many attempts. Please try again in 60 seconds.';

            return response()->json(['message' => $message, 'errors' => ['password' => [$message]], 'attempts_remaining' => $remaining], 422);
        }
        RateLimiter::clear($key);

        if ($user->account_status !== 'active') {
            return response()->json(['message' => $user->account_status === 'pending' ? 'Your account is awaiting activation.' : 'Your account is suspended. Contact an administrator.'], 403);
        }

        $minutes = $request->boolean('remember') ? config('deployment.remember_token_minutes') : config('deployment.token_minutes');
        $token = $user->createToken('api', ['*'], now()->addMinutes($minutes))->plainTextToken;
        $response = response()->json(['user' => $user, 'token' => $token]);
        if ($user->isAdmin()) {
            return $response->cookie('aeris_dashboard_token', $token, $request->boolean('remember') ? $minutes : 0, '/dashboard', null, (bool) config('session.secure') || $request->isSecure(), true, false, 'lax');
        }

        return $response->withoutCookie('aeris_dashboard_token', '/dashboard');
    }

    public function me(Request $request)
    {
        return ['user' => $request->user()];
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out.'])->withoutCookie('aeris_dashboard_token', '/dashboard');
    }
}
