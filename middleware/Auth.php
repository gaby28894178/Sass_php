<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../controllers/Http.php';
require_once __DIR__ . '/../models/PaypalEventModel.php';
require_once __DIR__ . '/Jwt.php';

function bearerToken(): ?string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null;
    $raw = $_SERVER['HTTP_X_AUTH_TOKEN'] ?? $_SERVER['HTTP_X_AUTHORIZATION'] ?? null;
    $cookie = $_COOKIE['token'] ?? null;

    $candidate = $header ?: ($raw ?: $cookie);
    if (!$candidate) {
        return null;
    }

    $candidate = trim((string) $candidate);
    if ($candidate === '') {
        return null;
    }

    if (preg_match('/^Bearer\s+(.+)$/i', $candidate, $m)) {
        return trim($m[1]);
    }

    return $candidate;
}

function requireAuth(): array
{
    $config = require __DIR__ . '/../config/config.php';
    $token = bearerToken();
    if (!$token) {
        jsonError('No autorizado', 401);
    }

    try {
        $payload = jwtDecode($token, $config['jwt']['secret']);
    } catch (Throwable $e) {
        jsonError('No autorizado', 401);
    }

    $clinicId = $payload['clinic_id'] ?? null;
    $userId = $payload['user_id'] ?? null;
    $role = $payload['role'] ?? null;

    if (!is_int($clinicId) || !is_int($userId) || !is_string($role)) {
        jsonError('No autorizado', 401);
    }

    return $payload;
}

function requireActiveClinic(int $clinicId): void
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT plan_status, paypal_subscription_id FROM clinics WHERE id = ?');
    $stmt->execute([$clinicId]);
    $row = $stmt->fetch();
    if (!$row) {
        jsonError('No autorizado', 401);
    }
    if (($row['plan_status'] ?? null) !== 'active') {
        jsonError('Plan inactivo', 402, ['plan_status' => $row['plan_status'] ?? null]);
    }

    $subId = ($row['paypal_subscription_id'] ?? null) ? (string) $row['paypal_subscription_id'] : null;
    clinicPaymentsEnsureNext12($clinicId, $subId, null);
}

function clinicCurrentPaymentFlag(int $clinicId): array
{
    $pdo = db();
    $now = new DateTimeImmutable('now');
    $year = (int) $now->format('Y');
    $month = (int) $now->format('n');

    try {
        $pdo->prepare('
            INSERT INTO clinic_payments (clinic_id, year, month, status)
            VALUES (?, ?, ?, "pending")
            ON DUPLICATE KEY UPDATE status = status
        ')->execute([$clinicId, $year, $month]);
    } catch (Throwable $e) {
    }

    $stmt = $pdo->prepare('SELECT status FROM clinic_payments WHERE clinic_id = ? AND year = ? AND month = ? LIMIT 1');
    $stmt->execute([$clinicId, $year, $month]);
    $status = $stmt->fetchColumn();
    $status = is_string($status) ? $status : null;

    return [
        'year' => $year,
        'month' => $month,
        'status' => $status,
        'paid' => $status === 'paid',
    ];
}

function requireWriteAccess(int $clinicId): void
{
    requireActiveClinic($clinicId);
    $flag = clinicCurrentPaymentFlag($clinicId);
    if (!($flag['paid'] ?? false)) {
        jsonError('Mes impago', 402, [
            'plan_status' => 'past_due',
            'year' => $flag['year'] ?? null,
            'month' => $flag['month'] ?? null,
            'status' => $flag['status'] ?? null,
        ]);
    }
}
