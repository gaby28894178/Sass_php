<?php

declare(strict_types=1);

require_once __DIR__ . '/../middleware/Auth.php';
require_once __DIR__ . '/../controllers/Http.php';
require_once __DIR__ . '/../models/PatientModel.php';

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
requireActiveClinic($clinicId);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

$historyPatientId = isset($_GET['history']) ? (int) $_GET['history'] : 0;
if ($historyPatientId > 0) {
    if ($method === 'GET') {
        jsonResponse(['ok' => true, 'items' => patientMedicalHistoryList($clinicId, $historyPatientId)]);
    }

    if ($method === 'POST') {
        requireWriteAccess($clinicId);
        $data = bodyData();
        $tipo = trim((string) ($data['tipo'] ?? 'nota'));
        $descripcion = trim((string) ($data['descripcion'] ?? ''));
        $analisisCategoria = trim((string) ($data['analisis_categoria'] ?? ''));
        $medicamentos = trim((string) ($data['medicamentos'] ?? ''));
        $tratamiento = trim((string) ($data['tratamiento'] ?? ''));
        $diagnostico = trim((string) ($data['diagnostico'] ?? ''));
        $atendido = (int) ($data['atendido'] ?? 0);
        if ($atendido !== 1) {
            $atendido = 0;
        }
        $doctorId = (int) ($data['doctor_id'] ?? 0);
        if ($doctorId <= 0) {
            $doctorId = 0;
        }

        $items = $data['items'] ?? [];
        if (!is_array($items)) {
            $items = [];
        }
        $items = array_values(array_filter(array_map(static fn ($v) => trim((string) $v), $items), static fn ($v) => $v !== ''));
        $estudiosJson = $items ? json_encode($items, JSON_UNESCAPED_UNICODE) : null;

        if ($tipo === 'analisis') {
            if ($analisisCategoria === '' || !$items) {
                jsonError('Seleccioná el tipo de estudio y los análisis a realizar', 422);
            }
            if ($descripcion === '') {
                $descripcion = 'Análisis (' . $analisisCategoria . '): ' . implode(', ', $items);
            }
        } else {
            if ($descripcion === '' && $medicamentos === '' && $tratamiento === '' && $diagnostico === '') {
                jsonError('Faltan campos obligatorios', 422);
            }
        }
        $fechaRaw = trim((string) ($data['fecha'] ?? ''));

        $fecha = '';
        if ($fechaRaw !== '') {
            $fecha = str_replace('T', ' ', $fechaRaw);
        } else {
            $fecha = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
        }

        try {
            $id = patientMedicalHistoryCreate(
                $clinicId,
                $historyPatientId,
                $tipo,
                $descripcion,
                $fecha,
                $analisisCategoria !== '' ? $analisisCategoria : null,
                $estudiosJson,
                $medicamentos !== '' ? $medicamentos : null,
                $tratamiento !== '' ? $tratamiento : null,
                $diagnostico !== '' ? $diagnostico : null,
                $atendido,
                $doctorId > 0 ? $doctorId : null,
                $userId > 0 ? $userId : null
            );
            jsonResponse(['ok' => true, 'id' => $id], 201);
        } catch (Throwable $e) {
            jsonError($e->getMessage(), 422);
        }
    }

    jsonError('Método no permitido', 405);
}

if ($method === 'GET') {
    jsonResponse(['ok' => true, 'items' => patientList($clinicId)]);
}

if ($method === 'POST') {
    requireWriteAccess($clinicId);
    $data = bodyData();
    $nombre = trim((string) ($data['nombre'] ?? ''));
    $dni = trim((string) ($data['dni'] ?? ''));
    $telefono = trim((string) ($data['telefono'] ?? ''));
    if ($nombre === '' || $dni === '' || $telefono === '') {
        jsonError('Faltan campos obligatorios', 422);
    }
    try {
        $id = patientCreate($clinicId, $nombre, $dni, $telefono);
        jsonResponse(['ok' => true, 'id' => $id], 201);
    } catch (Throwable $e) {
        jsonError('Error al crear paciente', 500);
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
    $dni = trim((string) ($data['dni'] ?? ''));
    $telefono = trim((string) ($data['telefono'] ?? ''));
    if ($nombre === '' || $dni === '' || $telefono === '') {
        jsonError('Faltan campos obligatorios', 422);
    }
    try {
        patientUpdate($clinicId, $id, $nombre, $dni, $telefono);
        jsonResponse(['ok' => true]);
    } catch (Throwable $e) {
        jsonError('Error al actualizar paciente', 500);
    }
}

if ($method === 'DELETE') {
    requireWriteAccess($clinicId);
    try {
        patientDelete($clinicId, $id);
        jsonResponse(['ok' => true]);
    } catch (Throwable $e) {
        jsonError('Error al borrar paciente', 500);
    }
}

jsonError('Método no permitido', 405);
