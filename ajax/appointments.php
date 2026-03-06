<?php

declare(strict_types=1);

require_once __DIR__ . '/../middleware/Auth.php';
require_once __DIR__ . '/../controllers/Http.php';
require_once __DIR__ . '/../models/AppointmentModel.php';
require_once __DIR__ . '/../models/PatientModel.php';
require_once __DIR__ . '/../models/ClinicModel.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../services/Whatsapp.php';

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
    jsonResponse(['ok' => true, 'items' => appointmentList($clinicId)]);
}

if ($method === 'POST') {
    requireWriteAccess($clinicId);
    $data = bodyData();
    $patientId = (int) ($data['patient_id'] ?? 0);
    $doctorId = (int) ($data['doctor_id'] ?? 0);
    $fechaRaw = trim((string) ($data['fecha'] ?? ''));
    $estado = trim((string) ($data['estado'] ?? 'pending'));

    if ($patientId <= 0 || $doctorId <= 0 || $fechaRaw === '') {
        jsonError('Faltan campos obligatorios', 422);
    }

    $fecha = str_replace('T', ' ', $fechaRaw);
    $validEstados = ['pending', 'confirmed', 'cancelled', 'done'];
    if (!in_array($estado, $validEstados, true)) {
        jsonError('Estado inválido', 422);
    }

    try {
        $id = appointmentCreate($clinicId, $patientId, $doctorId, $fecha, $estado);
        $whatsappSent = false;
        $config = require __DIR__ . '/../config/config.php';
        $wa = $config['whatsapp'];
        if ($wa['token'] && $wa['phone_number_id']) {
            $patient = patientFindById($clinicId, $patientId);
            $doctor = userFindByIdInClinic($clinicId, $doctorId);
            if ($patient && $doctor) {
                $to = trim((string) ($patient['telefono'] ?? ''));
                if ($to !== '') {
                    $msg = 'Hola ' . (string) $patient['nombre'] . ', tu turno es ' . $fecha . ' con ' . (string) $doctor['nombre'] . '.';
                    try {
                        whatsappSendText($wa['token'], $wa['phone_number_id'], $to, $msg);
                        $whatsappSent = true;
                    } catch (Throwable $e) {
                        $whatsappSent = false;
                    }
                }
            }
        }

        jsonResponse(['ok' => true, 'id' => $id, 'whatsapp_sent' => $whatsappSent], 201);
    } catch (Throwable $e) {
        jsonError($e->getMessage(), 422);
    }
}

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id <= 0) {
    jsonError('ID inválido', 422);
}

if ($method === 'PUT') {
    requireWriteAccess($clinicId);
    $data = bodyData();
    $patientId = (int) ($data['patient_id'] ?? 0);
    $doctorId = (int) ($data['doctor_id'] ?? 0);
    $fechaRaw = trim((string) ($data['fecha'] ?? ''));
    $estado = trim((string) ($data['estado'] ?? 'pending'));

    if ($patientId <= 0 || $doctorId <= 0 || $fechaRaw === '') {
        jsonError('Faltan campos obligatorios', 422);
    }

    $fecha = str_replace('T', ' ', $fechaRaw);
    $validEstados = ['pending', 'confirmed', 'cancelled', 'done'];
    if (!in_array($estado, $validEstados, true)) {
        jsonError('Estado inválido', 422);
    }

    try {
        appointmentUpdate($clinicId, $id, $patientId, $doctorId, $fecha, $estado);
        jsonResponse(['ok' => true]);
    } catch (Throwable $e) {
        jsonError($e->getMessage(), 422);
    }
}

if ($method === 'DELETE') {
    requireWriteAccess($clinicId);
    try {
        appointmentDelete($clinicId, $id);
        jsonResponse(['ok' => true]);
    } catch (Throwable $e) {
        jsonError('Error al borrar turno', 500);
    }
}

jsonError('Método no permitido', 405);
