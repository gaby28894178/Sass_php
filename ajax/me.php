<?php

declare(strict_types=1);

require_once __DIR__ . '/../middleware/Auth.php';
require_once __DIR__ . '/../controllers/Http.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../models/PaypalEventModel.php';
require_once __DIR__ . '/../services/Paypal.php';

function bodyData(): array
{
    $input = json_decode((string) file_get_contents('php://input'), true);
    if (is_array($input)) {
        return $input;
    }
    return $_POST;
}

$claims = requireAuth();
$clinicId = (int) $claims['clinic_id'];
$userId = (int) $claims['user_id'];

$pdo = db();
$stmt = $pdo->prepare('SELECT id, nombre, email, role FROM users WHERE id = ? AND clinic_id = ?');
$stmt->execute([$userId, $clinicId]);
$user = $stmt->fetch();

$stmt = $pdo->prepare('SELECT id, nombre, email, plan_status, paypal_subscription_id FROM clinics WHERE id = ?');
$stmt->execute([$clinicId]);
$clinic = $stmt->fetch();

if (!$user || !$clinic) {
    jsonError('No autorizado', 401);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'POST') {
    if (($user['role'] ?? null) !== 'admin') {
        jsonError('No autorizado', 403);
    }
    $data = bodyData();
    $action = (string) ($data['action'] ?? '');
    if ($action !== 'reset_db') {
        jsonError('Acción inválida', 422);
    }
    $confirm = trim((string) ($data['confirm'] ?? ''));
    if ($confirm !== 'BORRAR') {
        jsonError('Confirmación inválida', 422);
    }

    try {
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM appointments WHERE clinic_id = ?')->execute([$clinicId]);
        $pdo->prepare('DELETE FROM medical_history WHERE clinic_id = ?')->execute([$clinicId]);
        $pdo->prepare('DELETE FROM medicines WHERE clinic_id = ?')->execute([$clinicId]);
        $pdo->prepare('DELETE FROM patients WHERE clinic_id = ?')->execute([$clinicId]);
        $pdo->prepare('DELETE FROM users WHERE clinic_id = ? AND role = "doctor"')->execute([$clinicId]);
        $pdo->prepare('DELETE FROM clinic_payments WHERE clinic_id = ?')->execute([$clinicId]);
        $pdo->prepare('DELETE FROM paypal_events WHERE clinic_id = ?')->execute([$clinicId]);
        $pdo->prepare('UPDATE clinics SET plan_status = "past_due", paypal_subscription_id = NULL WHERE id = ?')->execute([$clinicId]);
        $pdo->commit();

        try {
            clinicPaymentsEnsureNext12($clinicId, null, null);
        } catch (Throwable $e) {
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        jsonError('Error al limpiar base de datos', 500);
    }

    jsonResponse(['ok' => true]);
}

if ($method !== 'GET') {
    jsonError('Método no permitido', 405);
}

$syncPaypal = isset($_GET['sync_paypal']) && (string) $_GET['sync_paypal'] === '1';
if ($syncPaypal && ($clinic['paypal_subscription_id'] ?? null)) {
    $config = require __DIR__ . '/../config/config.php';
    $paypal = $config['paypal'] ?? null;
    if (is_array($paypal) && ($paypal['client_id'] ?? null) && ($paypal['client_secret'] ?? null)) {
        $subscriptionId = (string) $clinic['paypal_subscription_id'];
        try {
            $accessToken = paypalAccessToken((string) ($paypal['mode'] ?? 'sandbox'), (string) $paypal['client_id'], (string) $paypal['client_secret']);
            $resp = paypalRequest((string) ($paypal['mode'] ?? 'sandbox'), 'GET', '/v1/billing/subscriptions/' . rawurlencode($subscriptionId), $accessToken, null);
            if (($resp['code'] ?? 0) >= 200 && ($resp['code'] ?? 0) < 300) {
                $ppStatus = (string) (($resp['json']['status'] ?? '') ?: '');
                $map = [
                    'ACTIVE' => 'active',
                    'SUSPENDED' => 'past_due',
                    'CANCELLED' => 'inactive',
                    'EXPIRED' => 'inactive',
                ];
                $newStatus = $map[$ppStatus] ?? null;
                if ($newStatus && $newStatus !== (string) ($clinic['plan_status'] ?? '')) {
                    $pdo->prepare('UPDATE clinics SET plan_status = ? WHERE id = ?')->execute([$newStatus, $clinicId]);
                    $clinic['plan_status'] = $newStatus;
                }
                if ($ppStatus === 'ACTIVE') {
                    $startTime = isset($resp['json']['start_time']) ? (string) $resp['json']['start_time'] : null;
                    clinicPaymentsEnsureNext12($clinicId, $subscriptionId, $startTime);

                    try {
                        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
                        $start = $now->modify('first day of this month')->setTime(0, 0, 0);
                        $end = $now->modify('+1 day')->setTime(0, 0, 0);
                        $txPath = '/v1/billing/subscriptions/' . rawurlencode($subscriptionId) . '/transactions?start_time=' . rawurlencode($start->format('Y-m-d\TH:i:s\Z')) . '&end_time=' . rawurlencode($end->format('Y-m-d\TH:i:s\Z'));
                        $txResp = paypalRequest((string) ($paypal['mode'] ?? 'sandbox'), 'GET', $txPath, $accessToken, null);
                        if (($txResp['code'] ?? 0) >= 200 && ($txResp['code'] ?? 0) < 300) {
                            $transactions = $txResp['json']['transactions'] ?? null;
                            if (is_array($transactions)) {
                                $minPeriod = $now->modify('first day of this month')->setTime(0, 0, 0);
                                $maxPeriod = $minPeriod->modify('+12 month');
                                foreach ($transactions as $t) {
                                    if (!is_array($t)) {
                                        continue;
                                    }
                                    $tStatus = (string) (($t['status'] ?? '') ?: '');
                                    if ($tStatus !== 'COMPLETED') {
                                        continue;
                                    }
                                    $tTime = (string) (($t['time'] ?? '') ?: '');
                                    if ($tTime === '') {
                                        continue;
                                    }
                                    try {
                                        $dt = new DateTimeImmutable($tTime);
                                    } catch (Throwable $e) {
                                        continue;
                                    }
                                    if ($dt < $minPeriod || $dt >= $maxPeriod) {
                                        continue;
                                    }
                                    $year = (int) $dt->format('Y');
                                    $month = (int) $dt->format('n');
                                    $paidAt = $dt->format('Y-m-d H:i:s');
                                    $txId = isset($t['id']) ? (string) $t['id'] : null;
                                    clinicPaymentsMarkStatus($clinicId, $year, $month, 'paid', $subscriptionId, null, $txId, $paidAt);
                                }
                            }
                        }
                    } catch (Throwable $e) {
                    }

                    try {
                        $paidCountStmt = $pdo->prepare('SELECT COUNT(*) FROM clinic_payments WHERE clinic_id = ? AND status = "paid"');
                        $paidCountStmt->execute([$clinicId]);
                        $paidCount = (int) $paidCountStmt->fetchColumn();
                        if ($paidCount === 0) {
                            $dt = null;
                            if ($startTime) {
                                try {
                                    $dt = new DateTimeImmutable($startTime);
                                } catch (Throwable $e) {
                                    $dt = null;
                                }
                            }
                            if ($dt) {
                                $nowUtc = new DateTimeImmutable('now', new DateTimeZone('UTC'));
                                $diff = $nowUtc->getTimestamp() - $dt->getTimestamp();
                                if ($diff >= 0 && $diff <= 86400 * 14) {
                                    $year = (int) $nowUtc->format('Y');
                                    $month = (int) $nowUtc->format('n');
                                    $paidAt = $nowUtc->format('Y-m-d H:i:s');
                                    clinicPaymentsMarkStatus($clinicId, $year, $month, 'paid', $subscriptionId, null, 'first_activation', $paidAt);
                                }
                            }
                        }
                    } catch (Throwable $e) {
                    }
                }
            }
        } catch (Throwable $e) {
        }
    }
}

jsonResponse([
    'ok' => true,
    'claims' => $claims,
    'plan_status' => $clinic['plan_status'],
    'user' => [
        'id' => (int) $user['id'],
        'nombre' => (string) $user['nombre'],
        'email' => (string) $user['email'],
        'role' => (string) $user['role'],
        'clinic_id' => $clinicId,
    ],
    'clinic' => [
        'id' => (int) $clinic['id'],
        'nombre' => (string) $clinic['nombre'],
        'email' => (string) $clinic['email'],
    ],
]);
