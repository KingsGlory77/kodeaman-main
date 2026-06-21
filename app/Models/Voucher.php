<?php

namespace App\Models;

use App\Exceptions\ImmutableFieldException;
use App\Exceptions\VoucherCannotBeRedeemedException;
use App\ValueObjects\VoucherCode;
use App\ValueObjects\Money;
use App\ValueObjects\Discount;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class Voucher extends Model
{
    use HasFactory;

    protected $guarded = ['id', 'usage_count'];

    protected $casts = [
        'is_active' => 'boolean',
        'is_expired' => 'boolean',
        'is_used_up' => 'boolean',
        'is_first_order_only' => 'boolean',
        'is_stackable' => 'boolean',
        'is_reusable' => 'boolean',
        'valid_from' => 'datetime',
        'valid_until' => 'datetime',
        'discount_value' => 'decimal:2',
        'min_purchase' => 'decimal:2',
        'max_discount' => 'decimal:2',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($voucher) {
            // Check discount value is positive
            if ($voucher->discount_value < 0) {
                throw new InvalidArgumentException('Discount cannot be negative');
            }

            // Check validity period
            if ($voucher->valid_until <= $voucher->valid_from) {
                throw new InvalidArgumentException('valid_until must be after valid_from');
            }

            // Check max_usage
            if ($voucher->max_usage <= 0) {
                throw new InvalidArgumentException('max_usage must be positive');
            }

            // Validate code format and normalize
            $code = VoucherCode::fromString($voucher->code);
            $voucher->code = $code->toString();
        });

        static::updating(function ($voucher) {
            if ($voucher->isDirty(['code', 'max_usage', 'valid_from'])) {
                throw new ImmutableFieldException('Cannot modify code, max_usage, or valid_from');
            }

            if ($voucher->isDirty('usage_count') && $voucher->usage_count < $voucher->getOriginal('usage_count')) {
                throw new InvalidArgumentException('usage_count cannot be decreased');
            }
        });
    }

    public function redemptions()
    {
        return $this->hasMany(VoucherRedemption::class);
    }

    public function isActive(): bool
    {
        return (bool) $this->is_active;
    }

    public function isWithinValidityPeriod(): bool
    {
        $now = now();
        return $now->greaterThanOrEqualTo($this->valid_from)
            && $now->lessThanOrEqualTo($this->valid_until);
    }

    public function hasRemainingUsage(): bool
    {
        return $this->usage_count < $this->max_usage;
    }

    public function hasUserExceededLimit(User $user): bool
    {
        if ($this->max_usage_per_user === null) {
            return false;
        }

        $userUsage = VoucherRedemption::where('voucher_id', $this->id)
            ->where('user_id', $user->id)
            ->count();

        return $userUsage >= $this->max_usage_per_user;
    }

    public function canBeRedeemed(User $user, Order $order): bool
    {
        if (!$this->isActive()) {
            throw new VoucherCannotBeRedeemedException('Voucher is inactive');
        }

        $now = now();
        if ($now->lessThan($this->valid_from)) {
            throw new VoucherCannotBeRedeemedException('Voucher is not valid yet');
        }

        if ($now->greaterThan($this->valid_until)) {
            throw new VoucherCannotBeRedeemedException('Voucher has expired');
        }

        if (!$this->hasRemainingUsage()) {
            throw new VoucherCannotBeRedeemedException('Voucher usage limit reached');
        }

        if ($this->hasUserExceededLimit($user)) {
            throw new VoucherCannotBeRedeemedException('Voucher user limit exceeded');
        }

        if ($this->is_first_order_only) {
            $otherOrdersCount = Order::where('user_id', $user->id)
                ->where('id', '!=', $order->id)
                ->count();
            if ($otherOrdersCount > 0) {
                throw new VoucherCannotBeRedeemedException('Voucher only for first order');
            }
        }

        $orderAmount = Money::fromRupiah((float) $order->amount);
        $minPurchaseAmount = Money::fromRupiah((float) $this->min_purchase);
        if ($orderAmount->toCents() < $minPurchaseAmount->toCents()) {
            throw new VoucherCannotBeRedeemedException('Minimum purchase not met');
        }

        return true;
    }

    public function calculateDiscountAmount(Order $order): Money
    {
        $discountType = \App\Enums\DiscountType::from($this->discount_type);
        $discountValueMoney = Money::fromRupiah((float) $this->discount_value);

        $discount = $discountType === \App\Enums\DiscountType::PERCENTAGE
            ? Discount::percentage((int) $this->discount_value)
            : Discount::fixed($discountValueMoney);

        $maxDiscountMoney = $this->max_discount !== null
            ? Money::fromRupiah((float) $this->max_discount)
            : null;

        return $discount->calculateDiscountAmount(
            Money::fromRupiah((float) $order->amount),
            $maxDiscountMoney
        );
    }

    public function redeem(User $user, Order $order, string $idempotencyKey): VoucherRedemption
    {
        $existing = VoucherRedemption::where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            return $existing;
        }

        $this->canBeRedeemed($user, $order);

        return DB::transaction(function() use ($user, $order, $idempotencyKey) {
            $voucher = self::lockForUpdate()->find($this->id);

            $existing = VoucherRedemption::where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return $existing;
            }

            $voucher->canBeRedeemed($user, $order);

            $voucher->usage_count++;
            $voucher->save();

            $discountVal = $voucher->calculateDiscountAmount($order);

            $redemption = VoucherRedemption::create([
                'voucher_id' => $voucher->id,
                'user_id' => $user->id,
                'order_id' => $order->id,
                'idempotency_key' => $idempotencyKey,
                'discount_amount' => (int) $discountVal->toRupiah(),
                'ip_address' => request()->ip(),
                'redeemed_at' => now(),
            ]);

            $this->usage_count = $voucher->usage_count;

            event(new \App\Events\VoucherRedeemed($voucher, $user));

            return $redemption;
        });
    }

    public function deactivate(string $reason): void
    {
        $this->is_active = false;
        $this->deactivated_reason = $reason;
        $this->deactivated_at = now();
        $this->save();

        event(new \App\Events\VoucherDeactivated($this, $reason));
    }
}
