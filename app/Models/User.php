<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * MODUL 1: User Model
 * 
 * MASALAH:
 * 1. Shallow model - hanya getter/setter, tidak ada business logic
 * 2. Tidak ada konsep lockout
 * 3. Tidak ada method untuk enforce security rules
 * 4. Semua field bisa diubah bebas (mass assignment)
 */
class User extends Authenticatable
{
    use HasFactory;
    use Notifiable;

    // MASALAH: Semua field fillable, tidak ada protection
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'locked_until' => 'datetime',
    ];

    protected static function newFactory(): Factory
    {
        return UserFactory::new();
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    public function canAttemptLogin(): bool
    {
        return ! $this->isLocked();
    }

    public function lockUntil(Carbon $until): void
    {
        $this->forceFill([
            'locked_until' => $until,
        ])->save();
    }

    public function unlock(): void
    {
        $this->forceFill([
            'locked_until' => null,
            'failed_login_attempts' => 0,
        ])->save();
    }

    public function incrementFailedAttempts(): void
    {
        $attempts = $this->failed_login_attempts + 1;
        $lockUntil = $attempts >= 5 ? now()->addMinutes(15) : null;

        $this->forceFill([
            'failed_login_attempts' => $attempts,
            'locked_until' => $lockUntil,
        ])->save();
    }

    public function clearFailedAttempts(): void
    {
        $this->forceFill([
            'failed_login_attempts' => 0,
            'locked_until' => null,
        ])->save();
    }

    public function recordFailedLoginAttempt(?string $ipAddress, ?string $userAgent, ?string $email = null): void
    {
        $attempts = $this->failed_login_attempts + 1;
        $lockUntil = $attempts >= 5 ? now()->addMinutes(15) : null;

        $this->forceFill([
            'failed_login_attempts' => $attempts,
            'locked_until' => $lockUntil,
        ])->save();

        $this->writeLoginAttempt(false, $ipAddress, $userAgent, $email, $lockUntil ? 'account_locked' : 'invalid_credentials');
    }

    public function recordSuccessfulLoginAttempt(?string $ipAddress, ?string $userAgent, ?string $email = null): void
    {
        $this->clearFailedLoginAttempts();
        $this->writeLoginAttempt(true, $ipAddress, $userAgent, $email);
    }

    public function clearFailedLoginAttempts(): void
    {
        $this->forceFill([
            'failed_login_attempts' => 0,
            'locked_until' => null,
        ])->save();
    }

    public function issueApiToken(?string $ipAddress, ?string $userAgent): string
    {
        $plainTextToken = Str::random(80);

        DB::table('api_tokens')->insert([
            'user_id' => $this->id,
            'token' => $plainTextToken,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'last_used_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $plainTextToken;
    }

    protected function writeLoginAttempt(
        bool $success,
        ?string $ipAddress,
        ?string $userAgent,
        ?string $email = null,
        ?string $failureReason = null
    ): void {
        DB::table('login_attempts')->insert([
            'user_id' => $this->id,
            'email' => $email ?? $this->email,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'success' => $success,
            'failure_reason' => $failureReason,
            'attempted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
