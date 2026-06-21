<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * MODUL 1: Authentication Controller
 * 
 * MASALAH YANG ADA:
 * 1. Tidak ada tracking login attempts - brute force attack possible
 * 2. Tidak ada lockout mechanism
 * 3. Session tidak ter-bind dengan device
 * 4. Validasi hanya di controller, tidak di domain model
 * 5. Tidak ada audit trail
 */
class AuthController extends Controller
{
    public function login(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $email = $validated['email'];

        // Cek jika harus lockout
        if (\App\Models\LoginAttempt::shouldLockout($email)) {
            return response()->json([
                'message' => 'Account locked. Try again in 15 minutes.'
            ], 429);
        }

        $user = User::where('email', $email)->first();

        if ($user && $user->isLocked()) {
            return response()->json([
                'message' => 'Account locked. Try again in 15 minutes.'
            ], 429);
        }

        $credentials = [
            'email' => $email,
            'password' => $validated['password'],
        ];

        if (! Auth::attempt($credentials)) {
            \App\Models\LoginAttempt::recordFailure($email, $request->ip());

            if ($user) {
                $user->incrementFailedAttempts();

                if ($user->fresh()->isLocked()) {
                    return response()->json([
                        'message' => 'Account locked. Try again in 15 minutes.'
                    ], 429);
                }
            }

            return response()->json([
                'message' => 'Invalid credentials'
            ], 401);
        }

        \App\Models\LoginAttempt::recordSuccess($email, $request->ip());
        \App\Models\LoginAttempt::clearAttempts($email);
        $user->clearFailedAttempts();

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }
        $token = $user->issueApiToken($request->ip(), $request->userAgent());

        return response()->json([
            'message' => 'Login successful',
            'token' => $token,
        ]);
    }

    public function register(Request $request)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'failed_login_attempts' => 0,
        ]);

        Auth::login($user);
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        return response()->json([
            'message' => 'Registration successful',
        ], 201);
    }

    public function logout(Request $request)
    {
        $bearerToken = $request->bearerToken();
        $apiToken = $bearerToken
            ? ApiToken::where('token', $bearerToken)->first()
            : null;
        $user = $apiToken ? User::find($apiToken->user_id) : Auth::user();

        if (! $user) {
            DB::table('logout_attempts')->insert([
                'user_id' => null,
                'email' => null,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'success' => false,
                'failure_reason' => 'unauthenticated_logout',
                'attempted_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return response()->json([
                'message' => 'Logout failed. User is not authenticated.',
            ], 401);
        }

        DB::table('logout_attempts')->insert([
            'user_id' => $user->id,
            'email' => $user->email,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'success' => true,
            'failure_reason' => null,
            'attempted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($apiToken) {
            $apiToken->delete();
        } elseif ($bearerToken) {
            DB::table('logout_attempts')->insert([
                'user_id' => $user->id,
                'email' => $user->email,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'success' => false,
                'failure_reason' => 'invalid_token',
                'attempted_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return response()->json([
                'message' => 'Logout failed. Token is invalid.',
            ], 401);
        }

        Auth::logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json([
            'message' => 'Logout successful',
        ]);
    }

    public function user(Request $request)
    {
        $token = ApiToken::where('token', $request->bearerToken())->first();

        if (! $token) {
            return response()->json([
                'message' => 'Unauthenticated'
            ], 401);
        }

        if ($token->ip_address !== $request->ip()) {
            $token->delete();

            return response()->json([
                'message' => 'Session invalidated due to device mismatch'
            ], 401);
        }

        $token->forceFill([
            'last_used_at' => now(),
        ])->save();

        return response()->json([
            'id' => $token->user_id,
            'email' => User::find($token->user_id)?->email,
        ]);
    }
}
