<?php

namespace App\Http\Controllers;

use App\Models\Wallet;
use App\ValueObjects\Money;
use App\Services\WalletTransferService;
use Illuminate\Http\Request;
use Exception;

class WalletController extends Controller
{
    protected $transferService;

    public function __construct(WalletTransferService $transferService)
    {
        $this->transferService = $transferService;
    }

    public function deposit(Request $request)
    {
        $request->validate([
            'wallet_id' => 'required|exists:wallets,id',
            'amount' => 'required|numeric|min:0',
        ]);

        try {
            $wallet = Wallet::find($request->wallet_id);
            $wallet->credit(Money::fromRupiah((float) $request->amount));
            return response()->json($wallet);
        } catch (Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function withdraw(Request $request)
    {
        $request->validate([
            'wallet_id' => 'required|exists:wallets,id',
            'amount' => 'required|numeric|min:0',
        ]);

        try {
            $wallet = Wallet::find($request->wallet_id);
            $wallet->debit(Money::fromRupiah((float) $request->amount));
            return response()->json($wallet);
        } catch (Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function transfer(Request $request)
    {
        $request->validate([
            'from_wallet_id' => 'required|exists:wallets,id',
            'to_wallet_id' => 'required|exists:wallets,id',
            'amount' => 'required|numeric|min:0',
        ]);

        try {
            $fromWallet = Wallet::find($request->from_wallet_id);
            $toWallet = Wallet::find($request->to_wallet_id);

            $transaction = $this->transferService->transfer(
                $fromWallet,
                $toWallet,
                Money::fromRupiah((float) $request->amount)
            );

            return response()->json([
                'transaction' => $transaction,
                'from' => $fromWallet->fresh(),
                'to' => $toWallet->fresh(),
            ]);
        } catch (Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function getBalance($id)
    {
        $wallet = Wallet::findOrFail($id);
        return response()->json(['balance' => $wallet->balance]);
    }
}
