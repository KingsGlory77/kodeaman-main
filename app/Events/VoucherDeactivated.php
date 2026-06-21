<?php

namespace App\Events;

use App\Models\Voucher;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class VoucherDeactivated
{
    use Dispatchable, SerializesModels;

    public function __construct(public Voucher $voucher, public string $reason) {}
}
