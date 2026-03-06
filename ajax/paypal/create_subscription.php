<?php

declare(strict_types=1);

require_once __DIR__ . '/../../controllers/Http.php';
require_once __DIR__ . '/../../middleware/Auth.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../models/ClinicModel.php';
require_once __DIR__ . '/../../models/PaypalEventModel.php';
require_once __DIR__ . '/../../services/Paypal.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    jsonError('Método no permitido', 405);
}

$claims = requireAuth();
$clinicId = (int) $claims['clinic_id'];

$config = require __DIR__ . '/../../config/config.php';
$paypal = $config['paypal'];

if (!$paypal['client_id'] || !$paypal['client_secret']) {
    jsonError('PayPal no configurado', 500);
}

$planId = (string) ($paypal['plan_id'] ?? '');
if ($planId === '') {
    $env = (string) env('APP_ENV', 'local');
    if ($env === 'production') {
        jsonError('PayPal no configurado', 500);
    }

    $cachePath = __DIR__ . '/../../storage/paypal_plan_id.txt';
    if (is_file($cachePath)) {
        $cached = trim((string) file_get_contents($cachePath));
        if ($cached !== '') {
            $planId = $cached;
        }
    }

    if ($planId === '') {
        try {
            $accessToken = paypalAccessToken($paypal['mode'], $paypal['client_id'], $paypal['client_secret']);
        } catch (Throwable $e) {
            jsonError('PayPal no disponible', 502);
        }

        try {
            $productResp = paypalRequest($paypal['mode'], 'POST', '/v1/catalogs/products', $accessToken, [
                'name' => 'MultiClinica',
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
            'frequency' => ['interval_unit' => 'MONTH', 'interval_count' => 1],
            'tenure_type' => 'REGULAR',
            'sequence' => 1,
            'total_cycles' => 0,
            'pricing_scheme' => [
                'fixed_price' => ['value' => '10.00', 'currency_code' => 'USD'],
            ],
        ];

        try {
            $planResp = paypalRequest($paypal['mode'], 'POST', '/v1/billing/plans', $accessToken, [
                'product_id' => $productId,
                'name' => 'Plan',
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

        @file_put_contents($cachePath, $planId);
    }
}

$pdo = db();
$stmt = $pdo->prepare('SELECT id, nombre, email, plan_status, paypal_subscription_id FROM clinics WHERE id = ?');
$stmt->execute([$clinicId]);
$clinic = $stmt->fetch();
if (!$clinic) {
    jsonError('No autorizado', 401);
}

if (($clinic['plan_status'] ?? null) === 'active') {
    jsonResponse(['ok' => true, 'plan_status' => 'active']);
}

try {
    $accessToken = paypalAccessToken($paypal['mode'], $paypal['client_id'], $paypal['client_secret']);
} catch (Throwable $e) {
    jsonError('PayPal no disponible', 502);
}

$baseUrl = currentBaseUrl();
$body = [
    'plan_id' => $planId,
    'custom_id' => (string) $clinicId,
    'subscriber' => [
        'name' => ['given_name' => (string) $clinic['nombre'], 'surname' => ''],
        'email_address' => (string) $clinic['email'],
    ],
    'application_context' => [
        'brand_name' => (string) $clinic['nombre'],
        'locale' => 'es-AR',
        'shipping_preference' => 'NO_SHIPPING',
        'user_action' => 'SUBSCRIBE_NOW',
        'return_url' => $baseUrl . '/?paypal=success',
        'cancel_url' => $baseUrl . '/?paypal=cancel',
    ],
];

try {
    $resp = paypalRequest($paypal['mode'], 'POST', '/v1/billing/subscriptions', $accessToken, $body, [
        'PayPal-Request-Id: sub_' . $clinicId . '_' . bin2hex(random_bytes(8)),
    ]);
} catch (Throwable $e) {
    jsonError('PayPal no disponible', 502);
}

if (($resp['code'] ?? 0) < 200 || ($resp['code'] ?? 0) >= 300) {
    jsonError('Error al crear suscripción', 502, ['paypal' => $resp['json'] ?? null]);
}

$json = $resp['json'];
$subscriptionId = (string) ($json['id'] ?? '');
if ($subscriptionId === '') {
    jsonError('Error al crear suscripción', 502);
}

$approveUrl = null;
foreach (($json['links'] ?? []) as $link) {
    if (($link['rel'] ?? null) === 'approve') {
        $approveUrl = (string) ($link['href'] ?? null);
        break;
    }
}
if (!$approveUrl) {
    jsonError('Error al crear suscripción', 502);
}

try {
    clinicSetPaypalSubscription($clinicId, $subscriptionId, (string) ($clinic['plan_status'] ?? 'inactive'));
} catch (Throwable $e) {
    jsonError('Error al guardar suscripción', 500);
}

try {
    clinicPaymentsEnsureNext12($clinicId, $subscriptionId, null);
} catch (Throwable $e) {
}

try {
    paypalEventLog(
        $clinicId,
        $subscriptionId,
        'SUBSCRIPTION.CREATED',
        null,
        $subscriptionId,
        (string) ($clinic['plan_status'] ?? 'inactive'),
        $json
    );
} catch (Throwable $e) {
}

jsonResponse([
    'ok' => true,
    'subscription_id' => $subscriptionId,
    'approve_url' => $approveUrl,
    'plan_status' => (string) ($clinic['plan_status'] ?? 'inactive'),
]);
