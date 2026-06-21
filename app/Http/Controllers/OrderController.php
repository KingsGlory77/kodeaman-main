<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Enums\OrderStatus;
use App\Exceptions\CannotRefundException;
use App\Exceptions\ImmutableFieldException;
use App\Exceptions\InvalidStateTransition;
use Illuminate\Http\Request;
use Exception;

class OrderController extends Controller
{
    public function create(Request $request)
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0'],
        ], [
            'amount.min' => 'Amount must be positive',
            'amount.numeric' => 'Amount must be positive',
        ]);

        try {
            $order = new Order();
            $order->user_id = auth()->id();
            $order->amount = $validated['amount'];
            $order->status = OrderStatus::PENDING;
            $order->order_date = now();
            $order->save();

            return response()->json($order);
        } catch (Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function pay($id)
    {
        $order = Order::findOrFail($id);

        try {
            $order->confirmPayment();
            return response()->json($order);
        } catch (Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function ship($id)
    {
        $order = Order::findOrFail($id);

        try {
            $order->ship();
            return response()->json($order);
        } catch (Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function deliver($id)
    {
        $order = Order::findOrFail($id);

        try {
            $order->confirmDelivery();
            return response()->json($order);
        } catch (Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function requestRefund(Request $request, $id)
    {
        $order = Order::findOrFail($id);

        try {
            $order->requestRefund($request->input('reason', ''));
            return response()->json($order);
        } catch (Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function approveRefund($id)
    {
        $order = Order::findOrFail($id);

        try {
            $order->approveRefund();
            return response()->json($order);
        } catch (Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function updateAmount(Request $request, $id)
    {
        $order = Order::findOrFail($id);

        try {
            $order->amount = $request->amount;
            $order->save();
            return response()->json($order);
        } catch (ImmutableFieldException $e) {
            return response()->json(['message' => 'Amount is immutable'], 422);
        } catch (Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
