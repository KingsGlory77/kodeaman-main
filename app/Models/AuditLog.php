<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Exception;

class AuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'event',
        'order_id',
        'user_id',
        'ip_address',
        'data',
    ];

    protected $casts = [
        'data' => 'array',
    ];

    protected static function boot()
    {
        parent::boot();

        static::updating(function ($model) {
            throw new Exception('Audit logs are immutable');
        });

        static::deleting(function ($model) {
            throw new Exception('Audit logs are immutable');
        });
    }
}
