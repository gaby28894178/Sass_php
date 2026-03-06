<?php

declare(strict_types=1);

require_once __DIR__ . '/../controllers/Http.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../models/ClinicModel.php';
require_once __DIR__ . '/../middleware/Jwt.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    jsonError('Método no permitido', 405);
}

$input = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

$email = trim((string) ($input['email'] ?? ''));
$password = (string) ($input['password'] ?? '');

if ($email === '' || $password === '') {
    jsonError('Email y contraseña son obligatorios', 422);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    jsonError('Email inválido', 422);
}

$user = userFindByEmail($email);
if (!$user) {
    jsonError('Credenciales inválidas', 401);
}

$ok = password_verify($password, (string) $user['password_hash']);
if (!$ok) {
    jsonError('Credenciales inválidas', 401);
}

$clinicId = (int) $user['clinic_id'];
$clinic = null;
try {
    $pdo = db();
    $stmt = $pdo->prepare('SELECT id, nombre, email, plan_status FROM clinics WHERE id = ?');
    $stmt->execute([$clinicId]);
    $clinic = $stmt->fetch() ?: null;
} catch (Throwable $e) {
    jsonError('Error al iniciar sesión', 500);
}
if (!$clinic) {
    jsonError('Credenciales inválidas', 401);
}

$config = require __DIR__ . '/../config/config.php';
$ttl = (int) $config['jwt']['ttl_seconds'];
$payload = [
    'iss' => $config['jwt']['issuer'],
    'clinic_id' => (int) $clinicId,
    'user_id' => (int) $user['id'],
    'role' => (string) $user['role'],
    'exp' => time() + max(60, $ttl),
];

$token = jwtEncode($payload, $config['jwt']['secret']);

$secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
setcookie('token', $token, [
    'expires' => time() + max(60, $ttl),
    'path' => '/',
    'secure' => $secure,
    'httponly' => false,
    'samesite' => 'Lax',
]);

jsonResponse([
    'ok' => true,
    'token' => $token,
    'plan_status' => $clinic['plan_status'],
    'user' => [
        'id' => (int) $user['id'],
        'nombre' => (string) $user['nombre'],
        'email' => (string) $user['email'],
        'role' => (string) $user['role'],
        'clinic_id' => (int) $clinicId,
    ],
    'clinic' => [
        'id' => (int) $clinic['id'],
        'nombre' => (string) $clinic['nombre'],
        'email' => (string) $clinic['email'],
    ],
]);
