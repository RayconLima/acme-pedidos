<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],
    'rabbitmq' => [
        'host' => env('RABBITMQ_HOST', 'localhost'),
        'port' => env('RABBITMQ_PORT', 5672),
        'user' => env('RABBITMQ_USER', 'guest'),
        'password' => env('RABBITMQ_PASSWORD', 'guest'),
        'vhost' => env('RABBITMQ_VHOST', '/'),
        'exchange' => env('RABBITMQ_EXCHANGE', 'acme.events'),
        'queue' => env('RABBITMQ_QUEUE', 'ms-orders.queue'),
        'status_queue' => env('RABBITMQ_STATUS_QUEUE', 'ms-orders.status.queue'),
        'retry_exchange' => env('RABBITMQ_RETRY_EXCHANGE', 'acme.events.retry'),
        'dead_letter_exchange' => env('RABBITMQ_DEAD_LETTER_EXCHANGE', 'acme.events.dead-letter'),
        'retry_delays_ms' => [1000, 5000, 15000],
    ],
    'order_tracking' => [
        'timeout' => (int) env('ORDER_TRACKING_TIMEOUT', 2),
        'services' => [
            'inventory' => env('INVENTORY_API_URL', 'http://ms-inventory-nginx-1'),
            'shipping' => env('SHIPPING_API_URL', 'http://ms-shipping-nginx-1'),
            'invoicing' => env('INVOICING_API_URL', 'http://ms-invoicing-nginx-1'),
            'notification' => env('NOTIFICATION_API_URL', 'http://ms-notification-nginx-1'),
        ],
    ],

];
