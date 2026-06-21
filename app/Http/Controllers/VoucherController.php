<?php

namespace App\Http\Controllers;

use App\Models\Voucher;
use App\Models\Order;
use App\ValueObjects\VoucherCode;
use App\Services\VoucherRedemptionService;
use Illuminate\Http\Request;
use Exception;

class VoucherController extends Controller
{
    protected $redemptionService;

    public function __construct(VoucherRedemptionService $redemptionService)
    {
        $this->redemptionService = $redemptionService;
    }

    public function redeem(Request $request)
    {
        $request->validate([
            'code' => 'required|string',
            'order_id' => 'required|exists:orders,id',
        ]);

        try {
            $user = $request->user();
            $order = Order::findOrFail($request->order_id);
            $code = VoucherCode::fromString($request->code);

            // Generate or fetch idempotency key
            $idempotencyKey = $request->header('X-Idempotency-Key')
                ?? md5($user->id . '-' . $code->toString() . '-' . $order->id);

            $redemption = $this->redemptionService->redeemVoucher(
                $code,
                $user,
                $order,
                $idempotencyKey
            );

            return response()->json([
                'message' => 'Voucher applied',
                'discount' => (int) $redemption->discount_amount
            ]);
        } catch (Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function apply(Request $request)
    {
        $request->validate([
            'code' => 'required|string',
            'order_id' => 'required|exists:orders,id',
        ]);

        try {
            $code = VoucherCode::fromString($request->code);
            $voucher = Voucher::where('code', $code->toString())->firstOrFail();
            $order = Order::findOrFail($request->order_id);

            $discount = $voucher->calculateDiscountAmount($order);

            return response()->json(['discount' => (int) $discount->toRupiah()]);
        } catch (Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function create(Request $request)
    {
        $request->validate([
            'code' => 'required|string',
            'discount_type' => 'required|string',
            'discount_value' => 'required|numeric',
            'min_purchase' => 'sometimes|numeric',
            'max_discount' => 'sometimes|numeric|nullable',
            'max_usage' => 'sometimes|integer',
            'valid_from' => 'required',
            'valid_until' => 'required',
        ]);

        try {
            $voucher = Voucher::create([
                'code' => $request->code,
                'discount_type' => $request->discount_type,
                'discount_value' => $request->discount_value,
                'min_purchase' => $request->min_purchase ?? 0,
                'max_discount' => $request->max_discount,
                'max_usage' => $request->max_usage ?? 1,
                'max_usage_per_user' => $request->max_usage_per_user ?? 1,
                'valid_from' => $request->valid_from,
                'valid_until' => $request->valid_until,
                'is_active' => true,
            ]);

            return response()->json($voucher);
        } catch (Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
