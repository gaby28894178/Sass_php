<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/bootstrap.php';

function appointmentList(int $clinicId): array
{
    $pdo = db();
    $sql = "
        SELECT 
            a.id,
            a.fecha,
            a.estado,
            p.id AS patient_id,
            p.nombre AS patient_nombre,
            p.telefono AS patient_telefono,
            u.id AS doctor_id,
            u.nombre AS doctor_nombre
        FROM appointments a
        JOIN patients p ON p.id = a.patient_id AND p.clinic_id = a.clinic_id
        JOIN users u ON u.id = a.doctor_id AND u.clinic_id = a.clinic_id
        WHERE a.clinic_id = ?
        ORDER BY a.fecha DESC, a.id DESC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$clinicId]);
    return $stmt->fetchAll() ?: [];
}

function appointmentCreate(int $clinicId, int $patientId, int $doctorId, string $fecha, string $estado): int
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT 1 FROM patients WHERE clinic_id = ? AND id = ?');
    $stmt->execute([$clinicId, $patientId]);
    if (!$stmt->fetchColumn()) {
        throw new RuntimeException('Paciente inválido');
    }

    $stmt = $pdo->prepare("SELECT 1 FROM users WHERE clinic_id = ? AND id = ? AND role = 'doctor'");
    $stmt->execute([$clinicId, $doctorId]);
    if (!$stmt->fetchColumn()) {
        throw new RuntimeException('Doctor inválido');
    }

    $stmt = $pdo->prepare('INSERT INTO appointments (clinic_id, patient_id, doctor_id, fecha, estado) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$clinicId, $patientId, $doctorId, $fecha, $estado]);
    return (int) $pdo->lastInsertId();
}

function appointmentUpdate(int $clinicId, int $id, int $patientId, int $doctorId, string $fecha, string $estado): void
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT 1 FROM appointments WHERE clinic_id = ? AND id = ?');
    $stmt->execute([$clinicId, $id]);
    if (!$stmt->fetchColumn()) {
        throw new RuntimeException('Turno inválido');
    }

    $stmt = $pdo->prepare('SELECT 1 FROM patients WHERE clinic_id = ? AND id = ?');
    $stmt->execute([$clinicId, $patientId]);
    if (!$stmt->fetchColumn()) {
        throw new RuntimeException('Paciente inválido');
    }

    $stmt = $pdo->prepare("SELECT 1 FROM users WHERE clinic_id = ? AND id = ? AND role = 'doctor'");
    $stmt->execute([$clinicId, $doctorId]);
    if (!$stmt->fetchColumn()) {
        throw new RuntimeException('Doctor inválido');
    }

    $stmt = $pdo->prepare('
        UPDATE appointments
        SET patient_id = ?, doctor_id = ?, fecha = ?, estado = ?
        WHERE clinic_id = ? AND id = ?
    ');
    $stmt->execute([$patientId, $doctorId, $fecha, $estado, $clinicId, $id]);
}

function appointmentUpdateStatus(int $clinicId, int $id, string $estado): void
{
    $pdo = db();
    $stmt = $pdo->prepare('UPDATE appointments SET estado = ? WHERE clinic_id = ? AND id = ?');
    $stmt->execute([$estado, $clinicId, $id]);
}

function appointmentDelete(int $clinicId, int $id): void
{
    $pdo = db();
    $stmt = $pdo->prepare('DELETE FROM appointments WHERE clinic_id = ? AND id = ?');
    $stmt->execute([$clinicId, $id]);
}

function appointmentFindById(int $clinicId, int $id): ?array
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT * FROM appointments WHERE clinic_id = ? AND id = ? LIMIT 1');
    $stmt->execute([$clinicId, $id]);
    $row = $stmt->fetch();
    return $row ?: null;
}
