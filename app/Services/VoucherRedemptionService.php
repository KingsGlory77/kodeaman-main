<?php

namespace App\Services;

use App\Exceptions\OrderAlreadyHasVoucherException;
use App\Exceptions\VoucherCannotBeRedeemedException;
use App\Models\Order;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherRedemption;
use App\ValueObjects\VoucherCode;

class VoucherRedemptionService
{
    public function redeemVoucher(
        VoucherCode $code,
        User $user,
        Order $order,
        string $idempotencyKey
    ): VoucherRedemption {
        $voucher = Voucher::where('code', $code->toString())->first();
        if (!$voucher) {
            throw new VoucherCannotBeRedeemedException('Voucher not found');
        }

        // Check if order already has a voucher applied
        $existingRedemptionForOrder = VoucherRedemption::where('order_id', $order->id)->exists();
        if ($existingRedemptionForOrder) {
            throw new OrderAlreadyHasVoucherException();
        }

        // Perform redemption (which handles lock and validation internally)
        return $voucher->redeem($user, $order, $idempotencyKey);
    }
}
