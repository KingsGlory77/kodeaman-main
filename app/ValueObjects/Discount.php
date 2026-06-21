<?php

namespace App\ValueObjects;

use App\Enums\DiscountType;
use InvalidArgumentException;

final class Discount
{
    private function __construct(
        private int $amountCents,
        private DiscountType $type
    ) {
        if ($amountCents < 0) {
            throw new InvalidArgumentException('Discount cannot be negative');
        }
        
        if ($type === DiscountType::PERCENTAGE && $amountCents > 10000) {
            throw new InvalidArgumentException('Percentage cannot exceed 100%');
        }
    }
    
    public static function percentage(int $percentage): self
    {
        return new self($percentage * 100, DiscountType::PERCENTAGE);
    }
    
    public static function fixed(Money $amount): self
    {
        return new self($amount->toCents(), DiscountType::FIXED);
    }
    
    public function apply(Money $originalPrice): Money
    {
        $discountAmount = $this->calculateDiscountAmount($originalPrice);
        $newAmount = $originalPrice->toCents() - $discountAmount->toCents();
        return Money::fromCents(max(0, $newAmount));
    }

    public function calculateDiscountAmount(Money $originalPrice, ?Money $maxDiscount = null): Money
    {
        if ($this->type === DiscountType::PERCENTAGE) {
            $discountCents = ($originalPrice->toCents() * $this->amountCents) / 10000;
            if ($maxDiscount !== null && $discountCents > $maxDiscount->toCents()) {
                return $maxDiscount;
            }
            return Money::fromCents((int) $discountCents);
        }

        // Fixed discount amount
        $discountCents = min($this->amountCents, $originalPrice->toCents());
        if ($maxDiscount !== null && $discountCents > $maxDiscount->toCents()) {
            return $maxDiscount;
        }
        return Money::fromCents($discountCents);
    }

    public function getAmountCents(): int
    {
        return $this->amountCents;
    }

    public function getType(): DiscountType
    {
        return $this->type;
    }
}
