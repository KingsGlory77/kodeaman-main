<?php

namespace App\Listeners;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Auth;

class LogOrderEvent
{
    public function handle(mixed $event): void
    {
        AuditLog::create([
            'event' => class_basename($event),
            'order_id' => $event->order->id,
            'user_id' => Auth::id(),
            'ip_address' => request()->ip() ?? '127.0.0.1',
            'data' => [
                'amount' => $event->order->amount,
                'status' => $event->order->status instanceof \BackedEnum ? $event->order->status->value : $event->order->status,
            ],
        ]);
    }
}
