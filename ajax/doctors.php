<?php

declare(strict_types=1);

require_once __DIR__ . '/../middleware/Auth.php';
require_once __DIR__ . '/../controllers/Http.php';
require_once __DIR__ . '/../models/ClinicModel.php';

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
requireActiveClinic($clinicId);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    jsonResponse(['ok' => true, 'items' => userFindDoctorsByClinic($clinicId)]);
}

if ($method === 'POST') {
    requireWriteAccess($clinicId);
    $data = bodyData();
    $nombre = trim((string) ($data['nombre'] ?? ''));
    $matricula = trim((string) ($data['matricula'] ?? ''));
    $telefono = trim((string) ($data['telefono'] ?? ''));
    $dni = trim((string) ($data['dni'] ?? ''));
    $email = trim((string) ($data['email'] ?? ''));
    $especialidad = trim((string) ($data['especialidad'] ?? ''));

    if ($nombre === '' || $matricula === '' || $telefono === '' || $dni === '' || $email === '' || $especialidad === '') {
        jsonError('Faltan campos obligatorios', 422);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        jsonError('Email inválido', 422);
    }

    try {
        $id = doctorCreate($clinicId, $nombre, $matricula, $telefono, $dni, $email, $especialidad);
        jsonResponse(['ok' => true, 'id' => $id], 201);
    } catch (Throwable $e) {
        jsonError($e->getMessage() ?: 'Error al crear médico', 422);
    }
}

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id <= 0) {
    jsonError('ID inválido', 422);
}

if ($method === 'PUT') {
    requireWriteAccess($clinicId);
    $data = bodyData();
    $nombre = trim((string) ($data['nombre'] ?? ''));
    $matricula = trim((string) ($data['matricula'] ?? ''));
    $telefono = trim((string) ($data['telefono'] ?? ''));
    $dni = trim((string) ($data['dni'] ?? ''));
    $email = trim((string) ($data['email'] ?? ''));
    $especialidad = trim((string) ($data['especialidad'] ?? ''));

    if ($nombre === '' || $matricula === '' || $telefono === '' || $dni === '' || $email === '' || $especialidad === '') {
        jsonError('Faltan campos obligatorios', 422);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        jsonError('Email inválido', 422);
    }

    try {
        doctorUpdate($clinicId, $id, $nombre, $matricula, $telefono, $dni, $email, $especialidad);
        jsonResponse(['ok' => true]);
    } catch (Throwable $e) {
        jsonError($e->getMessage() ?: 'Error al actualizar médico', 422);
    }
}

if ($method === 'DELETE') {
    requireWriteAccess($clinicId);
    try {
        doctorDelete($clinicId, $id);
        jsonResponse(['ok' => true]);
    } catch (Throwable $e) {
        jsonError('Error al borrar médico', 500);
    }
}

jsonError('Método no permitido', 405);
