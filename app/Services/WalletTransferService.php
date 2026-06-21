<?php

namespace App\Services;

use App\Exceptions\CannotTransferToSelfException;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\ValueObjects\Money;
use App\Enums\TransactionType;
use App\Enums\TransactionStatus;
use App\Events\WalletTransferred;
use Illuminate\Support\Facades\DB;

class WalletTransferService
{
    public function transfer(Wallet $from, Wallet $to, Money $amount): WalletTransaction
    {
        if ($from->id === $to->id) {
            throw new CannotTransferToSelfException();
        }

        return DB::transaction(function() use ($from, $to, $amount) {
            // Lock wallets in ascending order of ID to prevent deadlocks
            $firstId = min($from->id, $to->id);
            $secondId = max($from->id, $to->id);
            
            // Execute select for update on both wallets
            Wallet::lockForUpdate()->find($firstId);
            Wallet::lockForUpdate()->find($secondId);

            // Re-fetch clean instances
            $lockedFrom = Wallet::find($from->id);
            $lockedTo = Wallet::find($to->id);

            $lockedFrom->debit($amount, false);
            $lockedTo->credit($amount, false);

            $transaction = WalletTransaction::create([
                'from_wallet_id' => $lockedFrom->id,
                'to_wallet_id' => $lockedTo->id,
                'amount' => (int) $amount->toRupiah(),
                'type' => TransactionType::TRANSFER,
                'status' => TransactionStatus::COMPLETED,
            ]);

            event(new WalletTransferred($lockedFrom, $lockedTo, $amount));

            return $transaction;
        });
    }
}
