<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeadLetterEvent extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'event_id',
        'event_type',
        'source_queue',
        'exchange',
        'routing_key',
        'body',
        'headers',
        'failure_type',
        'failure_reason',
        'attempts',
        'failed_at',
        'replayed_at',
    ];

    protected $casts = [
        'headers' => 'array',
        'failed_at' => 'datetime',
        'replayed_at' => 'datetime',
    ];
}
