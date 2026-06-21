<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Exceptions\CannotRefundException;
use App\Exceptions\ImmutableFieldException;
use App\Exceptions\InvalidStateTransition;
use App\Events\OrderPaid;
use App\Events\OrderRefunded;
use App\ValueObjects\Money;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class Order extends Model
{
    use HasFactory;

    protected $guarded = ['id', 'amount', 'order_date', 'user_id'];

    protected $casts = [
        'status' => OrderStatus::class,
        'order_date' => 'datetime',
        'paid_at' => 'datetime',
        'shipped_at' => 'datetime',
        'delivered_at' => 'datetime',
        'refund_requested_at' => 'datetime',
        'refunded_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::saving(function ($order) {
            $status = $order->attributes['status'] ?? null;
            if ($status !== null && OrderStatus::tryFrom($status) === null) {
                throw new InvalidArgumentException("Invalid order status: {$status}");
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function setAmountAttribute($value)
    {
        if ($this->exists) {
            throw new ImmutableFieldException('amount');
        }

        $money = $value instanceof Money 
            ? $value 
            : Money::fromRupiah((float) $value);

        $this->attributes['amount'] = $money->toRupiah();
    }

    public function setStatusAttribute($value)
    {
        $this->attributes['status'] = $value instanceof OrderStatus ? $value->value : $value;
    }

    public function getStatusAttribute($value)
    {
        if ($value instanceof OrderStatus) {
            return $value->value;
        }
        return $value;
    }

    public function confirmPayment(): void
    {
        if ($this->status !== OrderStatus::PENDING->value) {
            throw new InvalidStateTransition('Cannot pay order in current state.');
        }

        $this->forceFill([
            'status' => OrderStatus::PAID,
            'paid_at' => now(),
            'is_paid' => true,
        ])->save();

        event(new OrderPaid($this));
    }

    public function ship(): void
    {
        if ($this->status !== OrderStatus::PAID->value) {
            throw new InvalidStateTransition('Cannot ship order that is not paid');
        }

        $this->forceFill([
            'status' => OrderStatus::SHIPPED,
            'shipped_at' => now(),
            'is_shipped' => true,
        ])->save();
    }

    public function confirmDelivery(): void
    {
        if ($this->status !== OrderStatus::SHIPPED->value) {
            throw new InvalidStateTransition('Cannot deliver order in current state.');
        }

        $this->forceFill([
            'status' => OrderStatus::DELIVERED,
            'delivered_at' => now(),
            'is_delivered' => true,
        ])->save();
    }

    public function requestRefund(string $reason): void
    {
        if ($this->status !== OrderStatus::DELIVERED->value) {
            throw new CannotRefundException('Can only refund delivered orders');
        }

        $this->forceFill([
            'status' => OrderStatus::REFUND_REQUESTED,
            'refund_requested_at' => now(),
            'refund_reason' => $reason,
        ])->save();
    }

    public function approveRefund(): void
    {
        if ($this->status !== OrderStatus::REFUND_REQUESTED->value) {
            throw new InvalidStateTransition('No refund request found');
        }

        $this->forceFill([
            'status' => OrderStatus::REFUNDED,
            'refunded_at' => now(),
            'is_refunded' => true,
            'is_refund_approved' => true,
            'refund_amount' => $this->amount,
        ])->save();

        event(new OrderRefunded($this));
    }
}
