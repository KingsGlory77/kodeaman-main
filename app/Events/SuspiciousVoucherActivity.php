<?php

namespace App\Events;

use App\Models\User;
use App\Models\Voucher;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SuspiciousVoucherActivity
{
    use Dispatchable, SerializesModels;

    public function __construct(public ?User $user, public Voucher $voucher, public string $reason) {}
}
