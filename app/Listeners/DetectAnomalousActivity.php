<?php

namespace App\Listeners;

use App\Events\WalletDebited;
use App\Models\WalletTransaction;

class DetectAnomalousActivity
{
    public function handle(WalletDebited $event): void
    {
        $recentTransactions = WalletTransaction::where('from_wallet_id', $event->wallet->id)
            ->where('created_at', '>', now()->subMinutes(5))
            ->count();

        // 10+ transactions in last 5 minutes triggers suspension
        if ($recentTransactions > 10) {
            $event->wallet->suspend('Anomaly detected');
        }
    }
}
