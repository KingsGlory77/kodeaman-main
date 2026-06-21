<?php

namespace App\Models;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use Illuminate\Database\Eloquent\Model;
use Exception;

class WalletTransaction extends Model
{
    protected $fillable = [
        'from_wallet_id',
        'to_wallet_id',
        'amount',
        'type',
        'status',
        'metadata',
    ];

    protected $casts = [
        'type' => TransactionType::class,
        'status' => TransactionStatus::class,
        'metadata' => 'array',
    ];

    protected static function boot()
    {
        parent::boot();

        static::updating(function ($model) {
            throw new Exception('Wallet transactions are immutable');
        });

        static::deleting(function ($model) {
            throw new Exception('Wallet transactions are immutable');
        });
    }
}
