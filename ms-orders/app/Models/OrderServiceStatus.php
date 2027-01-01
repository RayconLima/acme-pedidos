<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderServiceStatus extends Model
{
    protected $fillable = [
        'order_id',
        'service',
        'event_id',
        'source_event_id',
        'state',
        'status',
        'message',
        'occurred_at',
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
    ];
}
