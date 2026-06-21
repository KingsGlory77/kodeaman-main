<?php

namespace App\Events;

use App\Models\User;
use App\Models\Voucher;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class VoucherRedeemed
{
    use Dispatchable, SerializesModels;

    public function __construct(public Voucher $voucher, public User $user) {}
}
