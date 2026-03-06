<?php

declare(strict_types=1);

require_once __DIR__ . '/../controllers/Http.php';
require_once __DIR__ . '/../models/ClinicModel.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    jsonError('Método no permitido', 405);
}

$input = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

$nombre = trim((string) ($input['nombre'] ?? ''));
$email = trim((string) ($input['email'] ?? ''));
$password = (string) ($input['password'] ?? '');

if ($nombre === '' || $email === '' || $password === '') {
    jsonError('Faltan campos obligatorios', 422);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    jsonError('Email inválido', 422);
}
if (strlen($password) < 8) {
    jsonError('La contraseña debe tener al menos 8 caracteres', 422);
}

if (clinicFindByEmail($email)) {
    jsonError('Ya existe una clínica con ese email', 409);
}
if (userFindByEmail($email)) {
    jsonError('Ya existe un usuario con ese email', 409);
}

$hash = password_hash($password, PASSWORD_BCRYPT);
if ($hash === false) {
    jsonError('Error al procesar la contraseña', 500);
}

try {
    $clinicId = clinicCreate($nombre, $email, $hash);
    $userId = userCreate($clinicId, $nombre, $email, $hash, 'admin');
} catch (Throwable $e) {
    jsonError('Error al registrar', 500);
}

jsonResponse([
    'ok' => true,
    'clinic_id' => $clinicId,
    'user_id' => $userId,
    'plan_status' => 'inactive',
]);
