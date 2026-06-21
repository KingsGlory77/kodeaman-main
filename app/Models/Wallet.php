<?php

namespace App\Models;

use App\Exceptions\DailyLimitExceededException;
use App\Exceptions\InsufficientBalanceException;
use App\Exceptions\WalletSuspendedException;
use App\ValueObjects\Money;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Wallet extends Model
{
    use HasFactory;

    private const DAILY_LIMIT = 10000000; // Rp 10 million

    protected $fillable = [
        'user_id',
        'balance',
        'daily_spent',
        'daily_spent_date',
        'is_suspended',
        'suspended_reason',
        'suspended_at',
    ];

    protected $casts = [
        'balance' => 'decimal:2',
        'daily_spent' => 'decimal:2',
        'daily_spent_date' => 'date',
        'is_suspended' => 'boolean',
        'suspended_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function debit(Money $amount, bool $log = true): void
    {
        if ($this->is_suspended) {
            throw new WalletSuspendedException('Wallet is suspended');
        }

        if (!$this->canDebit($amount)) {
            throw new InsufficientBalanceException('Insufficient balance');
        }

        if ($this->exceedsDailyLimit($amount)) {
            throw new DailyLimitExceededException('Daily limit exceeded');
        }

        DB::transaction(function() use ($amount, $log) {
            // Pessimistic lock for race condition prevention
            $wallet = self::lockForUpdate()->find($this->id);

            if ($wallet->is_suspended) {
                throw new WalletSuspendedException('Wallet is suspended');
            }

            if (!$wallet->canDebit($amount)) {
                throw new InsufficientBalanceException('Insufficient balance');
            }

            if ($wallet->exceedsDailyLimit($amount)) {
                throw new DailyLimitExceededException('Daily limit exceeded');
            }

            $currentBalance = Money::fromRupiah((float) $wallet->balance);
            $newBalance = $currentBalance->subtract($amount);

            $wallet->updateDailySpent($amount);
            $wallet->balance = $newBalance->toRupiah();
            $wallet->save();

            // Sync original model fields
            $this->balance = $wallet->balance;
            $this->daily_spent = $wallet->daily_spent;
            $this->daily_spent_date = $wallet->daily_spent_date;

            if ($log) {
                \App\Models\WalletTransaction::create([
                    'from_wallet_id' => $wallet->id,
                    'to_wallet_id' => null,
                    'amount' => (int) $amount->toRupiah(),
                    'type' => \App\Enums\TransactionType::WITHDRAWAL,
                    'status' => \App\Enums\TransactionStatus::COMPLETED,
                ]);
            }

            event(new \App\Events\WalletDebited($this, $amount));
        });
    }

    public function credit(Money $amount, bool $log = true): void
    {
        if ($this->is_suspended) {
            throw new WalletSuspendedException('Wallet is suspended');
        }

        DB::transaction(function() use ($amount, $log) {
            $wallet = self::lockForUpdate()->find($this->id);

            if ($wallet->is_suspended) {
                throw new WalletSuspendedException('Wallet is suspended');
            }

            $currentBalance = Money::fromRupiah((float) $wallet->balance);
            $newBalance = $currentBalance->add($amount);

            $wallet->balance = $newBalance->toRupiah();
            $wallet->save();

            $this->balance = $wallet->balance;

            if ($log) {
                \App\Models\WalletTransaction::create([
                    'from_wallet_id' => null,
                    'to_wallet_id' => $wallet->id,
                    'amount' => (int) $amount->toRupiah(),
                    'type' => \App\Enums\TransactionType::DEPOSIT,
                    'status' => \App\Enums\TransactionStatus::COMPLETED,
                ]);
            }

            event(new \App\Events\WalletCredited($this, $amount));
        });
    }

    public function suspend(string $reason): void
    {
        $this->forceFill([
            'is_suspended' => true,
            'suspended_reason' => $reason,
            'suspended_at' => now(),
        ])->save();

        event(new \App\Events\WalletSuspended($this, $reason));
    }

    private function canDebit(Money $amount): bool
    {
        $currentBalance = Money::fromRupiah((float) $this->balance);
        return $currentBalance->isGreaterThanOrEqual($amount);
    }

    private function exceedsDailyLimit(Money $amount): bool
    {
        $today = now()->toDateString();
        $dailySpent = $this->daily_spent_date && $this->daily_spent_date->toDateString() === $today
            ? (float) $this->daily_spent
            : 0.0;

        $newSpent = Money::fromRupiah($dailySpent)->add($amount);
        return $newSpent->isGreaterThan(Money::fromRupiah(self::DAILY_LIMIT));
    }

    private function updateDailySpent(Money $amount): void
    {
        $today = now()->toDateString();
        $dailySpentDateStr = $this->daily_spent_date ? $this->daily_spent_date->toDateString() : null;

        if ($dailySpentDateStr !== $today) {
            $this->daily_spent = 0.0;
            $this->daily_spent_date = now();
        }

        $currentSpent = Money::fromRupiah((float) $this->daily_spent);
        $this->daily_spent = $currentSpent->add($amount)->toRupiah();
    }
}
