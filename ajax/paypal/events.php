<?php

declare(strict_types=1);

require_once __DIR__ . '/../../controllers/Http.php';
require_once __DIR__ . '/../../middleware/Auth.php';
require_once __DIR__ . '/../../models/PaypalEventModel.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    jsonError('Método no permitido', 405);
}

$claims = requireAuth();
$clinicId = (int) $claims['clinic_id'];

$limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 50;
$mode = (string) ($_GET['mode'] ?? 'payments');
if ($mode === 'events') {
    $items = paypalEventsListByClinic($clinicId, $limit);
    jsonResponse(['ok' => true, 'items' => $items]);
}

try {
    $subscriptionId = null;
    $pdo = db();
    $stmt = $pdo->prepare('SELECT paypal_subscription_id FROM clinics WHERE id = ? LIMIT 1');
    $stmt->execute([$clinicId]);
    $row = $stmt->fetch();
    if ($row && ($row['paypal_subscription_id'] ?? null)) {
        $subscriptionId = (string) $row['paypal_subscription_id'];
    }
    clinicPaymentsEnsureNext12($clinicId, $subscriptionId, null);
} catch (Throwable $e) {
}
$items = clinicPaymentsListByClinic($clinicId, $limit);

jsonResponse(['ok' => true, 'items' => $items]);
