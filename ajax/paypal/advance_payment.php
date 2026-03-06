<?php

declare(strict_types=1);

require_once __DIR__ . '/../../controllers/Http.php';
require_once __DIR__ . '/../../middleware/Auth.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../models/PaypalEventModel.php';
require_once __DIR__ . '/../../services/Paypal.php';

function bodyData(): array
{
    $input = json_decode((string) file_get_contents('php://input'), true);
    if (is_array($input)) {
        return $input;
    }
    return $_POST;
}

function nextPayableMonth(PDO $pdo, int $clinicId): ?array
{
    $now = new DateTimeImmutable('now');
    $y = (int) $now->format('Y');
    $m = (int) $now->format('n');

    $stmt = $pdo->prepare('
        SELECT year, month
        FROM clinic_payments
        WHERE clinic_id = ?
          AND status <> "paid"
          AND (year > ? OR (year = ? AND month >= ?))
        ORDER BY year ASC, month ASC
        LIMIT 1
    ');
    $stmt->execute([$clinicId, $y, $y, $m]);
    $row = $stmt->fetch();
    if ($row) {
        return ['year' => (int) $row['year'], 'month' => (int) $row['month']];
    }

    $stmt = $pdo->prepare('
        SELECT year, month
        FROM clinic_payments
        WHERE clinic_id = ?
          AND status <> "paid"
        ORDER BY year ASC, month ASC
        LIMIT 1
    ');
    $stmt->execute([$clinicId]);
    $row = $stmt->fetch();
    if ($row) {
        return ['year' => (int) $row['year'], 'month' => (int) $row['month']];
    }

    return null;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method !== 'POST') {
    jsonError('Método no permitido', 405);
}

$claims = requireAuth();
$clinicId = (int) $claims['clinic_id'];

$data = bodyData();
$action = (string) ($data['action'] ?? 'create');

$pdo = db();
clinicPaymentsEnsureNext12($clinicId, null, null);

$stmt = $pdo->prepare('SELECT id, nombre, email, plan_status, paypal_subscription_id FROM clinics WHERE id = ? LIMIT 1');
$stmt->execute([$clinicId]);
$clinic = $stmt->fetch();
if (!$clinic) {
    jsonError('No autorizado', 401);
}

$config = require __DIR__ . '/../../config/config.php';
$paypal = $config['paypal'];
if (!$paypal['client_id'] || !$paypal['client_secret']) {
    jsonError('PayPal no configurado', 500);
}

if ($action === 'create') {
    $period = nextPayableMonth($pdo, $clinicId);
    if (!$period) {
        jsonError('No hay pagos pendientes', 422);
    }

    $year = (int) $period['year'];
    $month = (int) $period['month'];

    $currency = (string) ($paypal['currency'] ?? 'USD');
    $value = (string) ($paypal['monthly_price'] ?? '10.00');

    try {
        $accessToken = paypalAccessToken($paypal['mode'], $paypal['client_id'], $paypal['client_secret']);
    } catch (Throwable $e) {
        jsonError('PayPal no disponible', 502);
    }

    $baseUrl = currentBaseUrl();
    $customId = 'clinic:' . $clinicId . '|period:' . $year . '-' . str_pad((string) $month, 2, '0', STR_PAD_LEFT);
    $body = [
        'intent' => 'CAPTURE',
        'purchase_units' => [
            [
                'custom_id' => $customId,
                'description' => 'Pago adelantado ' . $year . '-' . str_pad((string) $month, 2, '0', STR_PAD_LEFT),
                'amount' => [
                    'currency_code' => $currency,
                    'value' => $value,
                ],
            ],
        ],
        'application_context' => [
            'brand_name' => (string) ($clinic['nombre'] ?? 'MultiClinica'),
            'locale' => 'es-AR',
            'shipping_preference' => 'NO_SHIPPING',
            'user_action' => 'PAY_NOW',
            'return_url' => $baseUrl . '/?paypal=advance_success',
            'cancel_url' => $baseUrl . '/?paypal=advance_cancel',
        ],
    ];

    try {
        $resp = paypalRequest($paypal['mode'], 'POST', '/v2/checkout/orders', $accessToken, $body, [
            'PayPal-Request-Id: adv_' . $clinicId . '_' . $year . '_' . $month . '_' . bin2hex(random_bytes(8)),
        ]);
    } catch (Throwable $e) {
        jsonError('PayPal no disponible', 502);
    }

    if (($resp['code'] ?? 0) < 200 || ($resp['code'] ?? 0) >= 300) {
        jsonError('Error al crear pago', 502, ['paypal' => $resp['json'] ?? null]);
    }

    $json = $resp['json'];
    $orderId = (string) ($json['id'] ?? '');
    if ($orderId === '') {
        jsonError('Error al crear pago', 502);
    }

    $approveUrl = null;
    foreach (($json['links'] ?? []) as $link) {
        if (($link['rel'] ?? null) === 'approve') {
            $approveUrl = (string) ($link['href'] ?? null);
            break;
        }
    }
    if (!$approveUrl) {
        jsonError('Error al crear pago', 502);
    }

    try {
        $pdo->prepare('
            UPDATE clinic_payments
            SET resource_id = ?, paypal_subscription_id = ?
            WHERE clinic_id = ? AND year = ? AND month = ?
        ')->execute([
            $orderId,
            ($clinic['paypal_subscription_id'] ?? null) ? (string) $clinic['paypal_subscription_id'] : null,
            $clinicId,
            $year,
            $month,
        ]);
    } catch (Throwable $e) {
    }

    jsonResponse([
        'ok' => true,
        'approve_url' => $approveUrl,
        'order_id' => $orderId,
        'year' => $year,
        'month' => $month,
    ]);
}

if ($action === 'capture') {
    $orderId = trim((string) ($data['order_id'] ?? ''));
    if ($orderId === '') {
        jsonError('Falta order_id', 422);
    }

    try {
        $accessToken = paypalAccessToken($paypal['mode'], $paypal['client_id'], $paypal['client_secret']);
    } catch (Throwable $e) {
        jsonError('PayPal no disponible', 502);
    }

    try {
        $resp = paypalRequest($paypal['mode'], 'POST', '/v2/checkout/orders/' . rawurlencode($orderId) . '/capture', $accessToken, null);
    } catch (Throwable $e) {
        jsonError('PayPal no disponible', 502);
    }

    if (($resp['code'] ?? 0) < 200 || ($resp['code'] ?? 0) >= 300) {
        jsonError('Error al capturar pago', 502, ['paypal' => $resp['json'] ?? null]);
    }

    $json = $resp['json'];
    $capture = null;
    $pu = $json['purchase_units'][0]['payments']['captures'][0] ?? null;
    if (is_array($pu)) {
        $capture = $pu;
    }

    $status = (string) (($capture['status'] ?? '') ?: '');
    if ($status !== 'COMPLETED') {
        jsonError('Pago no completado', 409, ['paypal_status' => $status, 'paypal' => $json]);
    }

    $paidAt = null;
    if (isset($capture['update_time'])) {
        try {
            $dt = new DateTimeImmutable((string) $capture['update_time']);
            $paidAt = $dt->format('Y-m-d H:i:s');
        } catch (Throwable $e) {
            $paidAt = null;
        }
    }
    if (!$paidAt) {
        $paidAt = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
    }

    $captureId = isset($capture['id']) ? (string) $capture['id'] : null;

    $year = null;
    $month = null;
    $customId = $json['purchase_units'][0]['custom_id'] ?? null;
    if (is_string($customId) && preg_match('/period:(\d{4})-(\d{2})/', $customId, $m) === 1) {
        $year = (int) $m[1];
        $month = (int) $m[2];
    }

    if ($year && $month) {
        clinicPaymentsMarkStatus(
            $clinicId,
            $year,
            $month,
            'paid',
            ($clinic['paypal_subscription_id'] ?? null) ? (string) $clinic['paypal_subscription_id'] : null,
            $captureId,
            $orderId,
            $paidAt
        );
    } else {
        try {
            $stmt = $pdo->prepare('SELECT year, month FROM clinic_payments WHERE clinic_id = ? AND resource_id = ? LIMIT 1');
            $stmt->execute([$clinicId, $orderId]);
            $row = $stmt->fetch();
            if ($row) {
                $year = (int) $row['year'];
                $month = (int) $row['month'];
                clinicPaymentsMarkStatus(
                    $clinicId,
                    $year,
                    $month,
                    'paid',
                    ($clinic['paypal_subscription_id'] ?? null) ? (string) $clinic['paypal_subscription_id'] : null,
                    $captureId,
                    $orderId,
                    $paidAt
                );
            }
        } catch (Throwable $e) {
        }
    }

    jsonResponse([
        'ok' => true,
        'order_id' => $orderId,
        'capture_id' => $captureId,
        'paid_at' => $paidAt,
        'year' => $year,
        'month' => $month,
    ]);
}

jsonError('Acción inválida', 422);
