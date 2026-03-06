<?php

declare(strict_types=1);

require_once __DIR__ . '/../../controllers/Http.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../models/ClinicModel.php';
require_once __DIR__ . '/../../models/PaypalEventModel.php';
require_once __DIR__ . '/../../services/Paypal.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    jsonError('Método no permitido', 405);
}

$config = require __DIR__ . '/../../config/config.php';
$paypal = $config['paypal'];

if (!$paypal['client_id'] || !$paypal['client_secret'] || !$paypal['webhook_id']) {
    jsonError('PayPal no configurado', 500);
}

$raw = (string) file_get_contents('php://input');
$event = json_decode($raw, true);
if (!is_array($event)) {
    jsonError('Payload inválido', 400);
}

$headers = [
    'PAYPAL-TRANSMISSION-ID' => $_SERVER['HTTP_PAYPAL_TRANSMISSION_ID'] ?? null,
    'PAYPAL-TRANSMISSION-TIME' => $_SERVER['HTTP_PAYPAL_TRANSMISSION_TIME'] ?? null,
    'PAYPAL-TRANSMISSION-SIG' => $_SERVER['HTTP_PAYPAL_TRANSMISSION_SIG'] ?? null,
    'PAYPAL-CERT-URL' => $_SERVER['HTTP_PAYPAL_CERT_URL'] ?? null,
    'PAYPAL-AUTH-ALGO' => $_SERVER['HTTP_PAYPAL_AUTH_ALGO'] ?? null,
];

foreach ($headers as $k => $v) {
    if (!$v) {
        jsonError('Headers incompletos', 400);
    }
}

try {
    $accessToken = paypalAccessToken($paypal['mode'], $paypal['client_id'], $paypal['client_secret']);
} catch (Throwable $e) {
    jsonError('PayPal no disponible', 502);
}

$verifyBody = [
    'auth_algo' => $headers['PAYPAL-AUTH-ALGO'],
    'cert_url' => $headers['PAYPAL-CERT-URL'],
    'transmission_id' => $headers['PAYPAL-TRANSMISSION-ID'],
    'transmission_sig' => $headers['PAYPAL-TRANSMISSION-SIG'],
    'transmission_time' => $headers['PAYPAL-TRANSMISSION-TIME'],
    'webhook_id' => $paypal['webhook_id'],
    'webhook_event' => $event,
];

try {
    $resp = paypalRequest($paypal['mode'], 'POST', '/v1/notifications/verify-webhook-signature', $accessToken, $verifyBody);
} catch (Throwable $e) {
    jsonError('PayPal no disponible', 502);
}

if (($resp['code'] ?? 0) < 200 || ($resp['code'] ?? 0) >= 300) {
    jsonError('Verificación falló', 400);
}

$verificationStatus = (string) (($resp['json']['verification_status'] ?? '') ?: '');
if ($verificationStatus !== 'SUCCESS') {
    jsonError('Verificación falló', 400);
}

$eventType = (string) ($event['event_type'] ?? '');
$resource = $event['resource'] ?? null;
$subscriptionId = null;
$resourceId = null;
$resourceStatus = null;
$resourceTime = null;
if (is_array($resource)) {
    if (isset($resource['billing_agreement_id'])) {
        $subscriptionId = (string) $resource['billing_agreement_id'];
    } elseif (isset($resource['subscription_id'])) {
        $subscriptionId = (string) $resource['subscription_id'];
    } elseif (isset($resource['id'])) {
        $subscriptionId = (string) $resource['id'];
    }
    if (isset($resource['id'])) {
        $resourceId = (string) $resource['id'];
    }
    if (isset($resource['status'])) {
        $resourceStatus = (string) $resource['status'];
    }
    if (isset($resource['time'])) {
        $resourceTime = (string) $resource['time'];
    } elseif (isset($resource['create_time'])) {
        $resourceTime = (string) $resource['create_time'];
    } elseif (isset($resource['update_time'])) {
        $resourceTime = (string) $resource['update_time'];
    }
}

if (!$subscriptionId) {
    jsonResponse(['ok' => true, 'ignored' => true]);
}

$statusMap = [
    'BILLING.SUBSCRIPTION.ACTIVATED' => 'active',
    'BILLING.SUBSCRIPTION.UPDATED' => null,
    'BILLING.SUBSCRIPTION.CANCELLED' => 'inactive',
    'BILLING.SUBSCRIPTION.SUSPENDED' => 'past_due',
    'BILLING.SUBSCRIPTION.EXPIRED' => 'inactive',
    'BILLING.SUBSCRIPTION.PAYMENT.FAILED' => 'past_due',
];

$newStatus = $statusMap[$eventType] ?? null;
if ($newStatus) {
    try {
        clinicSetPlanStatusBySubscription($subscriptionId, $newStatus);
    } catch (Throwable $e) {
        jsonError('Error interno', 500);
    }
}

try {
    $pdo = db();
    $stmt = $pdo->prepare('SELECT id FROM clinics WHERE paypal_subscription_id = ? LIMIT 1');
    $stmt->execute([$subscriptionId]);
    $row = $stmt->fetch();
    if ($row) {
        $clinicId = (int) $row['id'];
        $paypalEventId = isset($event['id']) ? (string) $event['id'] : null;
        paypalEventLog($clinicId, $subscriptionId, $eventType, $paypalEventId, $resourceId ?: $subscriptionId, $resourceStatus ?: $newStatus, $event);

        if ($eventType === 'BILLING.SUBSCRIPTION.ACTIVATED' || $eventType === 'SUBSCRIPTION.CREATED') {
            clinicPaymentsEnsureNext12($clinicId, $subscriptionId, (string) ($event['create_time'] ?? ''));

            try {
                $paidCountStmt = $pdo->prepare('SELECT COUNT(*) FROM clinic_payments WHERE clinic_id = ? AND status = "paid"');
                $paidCountStmt->execute([$clinicId]);
                $paidCount = (int) $paidCountStmt->fetchColumn();
                if ($paidCount === 0) {
                    $dt = null;
                    $time = $resourceTime ?: (string) ($event['create_time'] ?? '');
                    if ($time !== '') {
                        try {
                            $dt = new DateTimeImmutable($time);
                        } catch (Throwable $e) {
                            $dt = null;
                        }
                    }
                    if (!$dt) {
                        $dt = new DateTimeImmutable('now');
                    }
                    $year = (int) $dt->format('Y');
                    $month = (int) $dt->format('n');
                    $paidAt = $dt->format('Y-m-d H:i:s');
                    clinicPaymentsMarkStatus($clinicId, $year, $month, 'paid', $subscriptionId, $paypalEventId, $resourceId ?: $subscriptionId, $paidAt);
                }
            } catch (Throwable $e) {
            }
        }

        $isPaid = ($eventType === 'BILLING.SUBSCRIPTION.PAYMENT.COMPLETED' || $eventType === 'PAYMENT.SALE.COMPLETED');
        $isFailed = ($eventType === 'BILLING.SUBSCRIPTION.PAYMENT.FAILED' || $eventType === 'PAYMENT.SALE.DENIED');
        if ($isPaid || $isFailed) {
            $dt = null;
            $time = $resourceTime ?: (string) ($event['create_time'] ?? '');
            if ($time !== '') {
                try {
                    $dt = new DateTimeImmutable($time);
                } catch (Throwable $e) {
                    $dt = null;
                }
            }
            if (!$dt) {
                $dt = new DateTimeImmutable('now');
            }
            $year = (int) $dt->format('Y');
            $month = (int) $dt->format('n');
            $paidAt = $dt->format('Y-m-d H:i:s');
            clinicPaymentsMarkStatus($clinicId, $year, $month, $isPaid ? 'paid' : 'failed', $subscriptionId, $paypalEventId, $resourceId, $paidAt);
        }
    }
} catch (Throwable $e) {
}

jsonResponse(['ok' => true]);
