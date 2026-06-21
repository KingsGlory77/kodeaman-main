<?php

namespace App\ValueObjects;

use InvalidArgumentException;

final class VoucherCode
{
    private function __construct(private string $code)
    {
        if (empty($code)) {
            throw new InvalidArgumentException('Voucher code cannot be empty');
        }
        
        if (!preg_match('/^[A-Z0-9]{3,12}$/', $code)) {
            throw new InvalidArgumentException('Invalid voucher code format');
        }
    }
    
    public static function fromString(string $code): self
    {
        // Normalize: uppercase, trim
        $normalized = strtoupper(trim($code));
        return new self($normalized);
    }
    
    public function toString(): string
    {
        return $this->code;
    }
    
    public function equals(VoucherCode $other): bool
    {
        return $this->code === $other->code;
    }
}
