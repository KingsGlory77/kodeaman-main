<?php

namespace Database\Factories;

use App\Models\Voucher;
use Illuminate\Database\Eloquent\Factories\Factory;

class VoucherFactory extends Factory
{
    protected $model = Voucher::class;

    public function definition(): array
    {
        return [
            'code' => 'DEFAULT10',
            'discount_type' => 'fixed',
            'discount_value' => 10000,
            'min_purchase' => 0,
            'max_discount' => 10000,
            'max_usage' => 10,
            'usage_count' => 0,
            'max_usage_per_user' => null,
            'valid_from' => now(),
            'valid_until' => now()->addDays(7),
            'is_active' => true,
        ];
    }
}
