<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

return [
    'db' => [
        'host' => env('DB_HOST', '127.0.0.1'),
        'port' => (int) env('DB_PORT', '4343'),
        'name' => env('DB_NAME', 'multiclinica'),
        'user' => env('DB_USER', 'root'),
        'pass' => env('DB_PASS', ''),
        'charset' => env('DB_CHARSET', 'utf8mb4'),
    ],
    'jwt' => [
        'secret' => env('JWT_SECRET', 'dev-secret-change-me'),
        'issuer' => env('JWT_ISSUER', 'multiclinica'),
        'ttl_seconds' => (int) env('JWT_TTL_SECONDS', '3600'),
    ],
    'paypal' => [
        'mode' => env('PAYPAL_MODE', 'sandbox'),
        'client_id' => env('PAYPAL_CLIENT_ID'),
        'client_secret' => env('PAYPAL_CLIENT_SECRET'),
        'plan_id' => env('PAYPAL_PLAN_ID'),
        'webhook_id' => env('PAYPAL_WEBHOOK_ID'),
        'currency' => env('PAYPAL_CURRENCY', 'USD'),
        'monthly_price' => env('PAYPAL_MONTHLY_PRICE', '10.00'),
    ],
    'whatsapp' => [
        'token' => env('WHATSAPP_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
    ],
];
