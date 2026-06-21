<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoginAttempt extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'email',
        'ip_address',
        'user_agent',
        'success',
        'failure_reason',
        'attempted_at',
    ];

    protected $casts = [
        'success' => 'boolean',
        'attempted_at' => 'datetime',
    ];

    public static function recordFailure(string $email, string $ip): void
    {
        $user = User::where('email', $email)->first();
        static::create([
            'user_id' => $user?->id,
            'email' => $email,
            'ip_address' => $ip,
            'user_agent' => request()->userAgent(),
            'success' => false,
            'failure_reason' => 'invalid_credentials',
            'attempted_at' => now(),
        ]);
    }

    public static function recordSuccess(string $email, string $ip): void
    {
        $user = User::where('email', $email)->first();
        static::create([
            'user_id' => $user?->id,
            'email' => $email,
            'ip_address' => $ip,
            'user_agent' => request()->userAgent(),
            'success' => true,
            'attempted_at' => now(),
        ]);
    }

    public static function shouldLockout(string $email): bool
    {
        return static::where('email', $email)
            ->where('success', false)
            ->where('attempted_at', '>=', now()->subMinutes(15))
            ->count() >= 5;
    }

    public static function clearAttempts(string $email): void
    {
        static::where('email', $email)->delete();
    }
}
