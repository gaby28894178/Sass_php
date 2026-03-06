<?php

declare(strict_types=1);

require_once __DIR__ . '/../../controllers/Http.php';
require_once __DIR__ . '/../../middleware/Auth.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../services/Paypal.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    jsonError('Método no permitido', 405);
}

$env = (string) env('APP_ENV', 'local');
if ($env === 'production') {
    jsonError('No permitido', 403);
}

$claims = requireAuth();
$role = (string) ($claims['role'] ?? '');
if ($role !== 'admin') {
    jsonError('No autorizado', 403);
}

$config = require __DIR__ . '/../../config/config.php';
$paypal = $config['paypal'];

if (!$paypal['client_id'] || !$paypal['client_secret']) {
    jsonError('PayPal no configurado', 500);
}

$input = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

$currency = strtoupper(trim((string) ($input['currency_code'] ?? 'USD')));
$value = trim((string) ($input['value'] ?? '10.00'));
$intervalUnit = strtoupper(trim((string) ($input['interval_unit'] ?? 'MONTH')));
$intervalCount = (int) ($input['interval_count'] ?? 1);

if (!preg_match('/^[A-Z]{3}$/', $currency)) {
    jsonError('Moneda inválida', 422);
}
if (!preg_match('/^\d+(\.\d{1,2})?$/', $value)) {
    jsonError('Monto inválido', 422);
}
if (!in_array($intervalUnit, ['DAY', 'WEEK', 'MONTH', 'YEAR'], true)) {
    jsonError('Intervalo inválido', 422);
}
if ($intervalCount < 1 || $intervalCount > 12) {
    jsonError('Intervalo inválido', 422);
}

try {
    $accessToken = paypalAccessToken($paypal['mode'], $paypal['client_id'], $paypal['client_secret']);
} catch (Throwable $e) {
    jsonError('PayPal no disponible', 502);
}

$productName = 'MultiClinica';
$planName = 'Plan';

try {
    $productResp = paypalRequest($paypal['mode'], 'POST', '/v1/catalogs/products', $accessToken, [
        'name' => $productName,
        'description' => 'Suscripción MultiClinica',
        'type' => 'SERVICE',
        'category' => 'SOFTWARE',
    ], [
        'PayPal-Request-Id: prod_' . bin2hex(random_bytes(10)),
    ]);
} catch (Throwable $e) {
    jsonError('PayPal no disponible', 502);
}

if (($productResp['code'] ?? 0) < 200 || ($productResp['code'] ?? 0) >= 300) {
    jsonError('Error al crear producto', 502, ['paypal' => $productResp['json'] ?? null]);
}

$productId = (string) (($productResp['json']['id'] ?? '') ?: '');
if ($productId === '') {
    jsonError('Error al crear producto', 502);
}

$billingCycle = [
    'frequency' => [
        'interval_unit' => $intervalUnit,
        'interval_count' => $intervalCount,
    ],
    'tenure_type' => 'REGULAR',
    'sequence' => 1,
    'total_cycles' => 0,
    'pricing_scheme' => [
        'fixed_price' => [
            'value' => $value,
            'currency_code' => $currency,
        ],
    ],
];

try {
    $planResp = paypalRequest($paypal['mode'], 'POST', '/v1/billing/plans', $accessToken, [
        'product_id' => $productId,
        'name' => $planName,
        'description' => 'Plan de suscripción MultiClinica',
        'billing_cycles' => [$billingCycle],
        'payment_preferences' => [
            'auto_bill_outstanding' => true,
            'setup_fee_failure_action' => 'CONTINUE',
            'payment_failure_threshold' => 3,
        ],
    ], [
        'PayPal-Request-Id: plan_' . bin2hex(random_bytes(10)),
    ]);
} catch (Throwable $e) {
    jsonError('PayPal no disponible', 502);
}

if (($planResp['code'] ?? 0) < 200 || ($planResp['code'] ?? 0) >= 300) {
    jsonError('Error al crear plan', 502, ['paypal' => $planResp['json'] ?? null]);
}

$planId = (string) (($planResp['json']['id'] ?? '') ?: '');
if ($planId === '') {
    jsonError('Error al crear plan', 502);
}

jsonResponse([
    'ok' => true,
    'product_id' => $productId,
    'plan_id' => $planId,
    'currency_code' => $currency,
    'value' => $value,
    'interval_unit' => $intervalUnit,
    'interval_count' => $intervalCount,
]);
