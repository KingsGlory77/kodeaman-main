<?php

namespace App\Listeners;

use App\Events\VoucherRedeemed;
use App\Events\SuspiciousVoucherActivity;
use App\Models\VoucherRedemption;

class DetectVoucherAbuse
{
    public function handle(VoucherRedeemed $event): void
    {
        $user = $event->user;
        $voucher = $event->voucher;

        // 1. Same user redemptions in last hour (> 5)
        $recentHourUserCount = VoucherRedemption::where('user_id', $user->id)
            ->where('created_at', '>', now()->subHour())
            ->count();

        if ($recentHourUserCount > 5) {
            $voucher->deactivate('Abuse detected: too many redemptions in an hour');
            event(new SuspiciousVoucherActivity($user, $voucher, 'Too many redemptions from user in 1 hour'));
            return;
        }

        // 2. Same user redemptions in last 5 minutes (> 10)
        $recentFiveMinUserCount = VoucherRedemption::where('user_id', $user->id)
            ->where('created_at', '>', now()->subMinutes(5))
            ->count();

        if ($recentFiveMinUserCount > 10) {
            $voucher->deactivate('Abuse detected: too many redemptions in 5 minutes');
            event(new SuspiciousVoucherActivity($user, $voucher, 'Too many redemptions from user in 5 minutes'));
            return;
        }

        // 3. Unique IPs for this voucher in last hour (> 50)
        $uniqueIPs = VoucherRedemption::where('voucher_id', $voucher->id)
            ->where('created_at', '>', now()->subHour())
            ->distinct('ip_address')
            ->count();

        if ($uniqueIPs > 50) {
            $voucher->deactivate('Abuse detected: too many unique IPs');
            event(new SuspiciousVoucherActivity(null, $voucher, 'Too many unique IPs'));
        }
    }
}
