<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderReservation extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'event_id',
        'order_id',
        'status',
        'message',
    ];
}
