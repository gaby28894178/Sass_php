<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/bootstrap.php';

function patientList(int $clinicId): array
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT id, nombre, dni, telefono, created_at FROM patients WHERE clinic_id = ? ORDER BY id DESC');
    $stmt->execute([$clinicId]);
    return $stmt->fetchAll() ?: [];
}

function patientCreate(int $clinicId, string $nombre, string $dni, string $telefono): int
{
    $pdo = db();
    $stmt = $pdo->prepare('INSERT INTO patients (clinic_id, nombre, dni, telefono) VALUES (?, ?, ?, ?)');
    $stmt->execute([$clinicId, $nombre, $dni, $telefono]);
    return (int) $pdo->lastInsertId();
}

function patientUpdate(int $clinicId, int $id, string $nombre, string $dni, string $telefono): void
{
    $pdo = db();
    $stmt = $pdo->prepare('UPDATE patients SET nombre = ?, dni = ?, telefono = ? WHERE clinic_id = ? AND id = ?');
    $stmt->execute([$nombre, $dni, $telefono, $clinicId, $id]);
}

function patientDelete(int $clinicId, int $id): void
{
    $pdo = db();
    $stmt = $pdo->prepare('DELETE FROM patients WHERE clinic_id = ? AND id = ?');
    $stmt->execute([$clinicId, $id]);
}

function patientFindById(int $clinicId, int $id): ?array
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT * FROM patients WHERE clinic_id = ? AND id = ? LIMIT 1');
    $stmt->execute([$clinicId, $id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function medicalHistoryEnsureSchema(PDO $pdo): void
{
    $stmt = $pdo->prepare('
        SELECT 1
        FROM INFORMATION_SCHEMA.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = "medical_history"
        LIMIT 1
    ');
    $stmt->execute();
    $exists = (bool) $stmt->fetchColumn();
    if (!$exists) {
        $pdo->exec('
            CREATE TABLE medical_history (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                clinic_id INT UNSIGNED NOT NULL,
                patient_id INT UNSIGNED NOT NULL,
                tipo ENUM("interconsulta","analisis","medicamento","nota") NOT NULL DEFAULT "nota",
                descripcion TEXT NOT NULL,
                fecha DATETIME NOT NULL,
                analisis_categoria VARCHAR(40) NULL,
                estudios_json LONGTEXT NULL,
                medicamentos TEXT NULL,
                tratamiento TEXT NULL,
                diagnostico TEXT NULL,
                doctor_id INT UNSIGNED NULL,
                atendido TINYINT(1) NOT NULL DEFAULT 0,
                created_by_user_id INT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_medhist_clinic_id (clinic_id),
                KEY idx_medhist_patient_id (patient_id),
                KEY idx_medhist_doctor_id (doctor_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
        return;
    }

    $checks = [
        'tipo' => 'ALTER TABLE medical_history ADD COLUMN tipo ENUM("interconsulta","analisis","medicamento","nota") NOT NULL DEFAULT "nota"',
        'analisis_categoria' => 'ALTER TABLE medical_history ADD COLUMN analisis_categoria VARCHAR(40) NULL',
        'estudios_json' => 'ALTER TABLE medical_history ADD COLUMN estudios_json LONGTEXT NULL',
        'medicamentos' => 'ALTER TABLE medical_history ADD COLUMN medicamentos TEXT NULL',
        'tratamiento' => 'ALTER TABLE medical_history ADD COLUMN tratamiento TEXT NULL',
        'diagnostico' => 'ALTER TABLE medical_history ADD COLUMN diagnostico TEXT NULL',
        'doctor_id' => 'ALTER TABLE medical_history ADD COLUMN doctor_id INT UNSIGNED NULL',
        'atendido' => 'ALTER TABLE medical_history ADD COLUMN atendido TINYINT(1) NOT NULL DEFAULT 0',
        'created_by_user_id' => 'ALTER TABLE medical_history ADD COLUMN created_by_user_id INT UNSIGNED NULL',
    ];

    $existsStmt = $pdo->prepare('
        SELECT 1
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = "medical_history"
          AND COLUMN_NAME = ?
        LIMIT 1
    ');

    foreach ($checks as $col => $ddl) {
        $existsStmt->execute([$col]);
        $has = (bool) $existsStmt->fetchColumn();
        if ($has) {
            continue;
        }
        $pdo->exec($ddl);
    }
}

function patientMedicalHistoryList(int $clinicId, int $patientId, int $limit = 100): array
{
    $pdo = db();
    medicalHistoryEnsureSchema($pdo);
    $limit = max(1, min(500, $limit));
    $stmt = $pdo->prepare('
        SELECT
            mh.id,
            mh.tipo,
            mh.descripcion,
            mh.fecha,
            mh.analisis_categoria,
            mh.estudios_json,
            mh.medicamentos,
            mh.tratamiento,
            mh.atendido,
            mh.diagnostico,
            mh.doctor_id,
            mh.created_at,
            mh.created_by_user_id,
            u.nombre AS created_by_nombre,
            d.nombre AS doctor_nombre
        FROM medical_history mh
        JOIN patients p ON p.id = mh.patient_id AND p.clinic_id = mh.clinic_id
        LEFT JOIN users u ON u.id = mh.created_by_user_id AND u.clinic_id = mh.clinic_id
        LEFT JOIN users d ON d.id = mh.doctor_id AND d.clinic_id = mh.clinic_id AND d.role = "doctor"
        WHERE mh.clinic_id = ?
          AND mh.patient_id = ?
        ORDER BY mh.fecha DESC, mh.id DESC
        LIMIT ' . $limit . '
    ');
    $stmt->execute([$clinicId, $patientId]);
    return $stmt->fetchAll() ?: [];
}

function patientMedicalHistoryCreate(
    int $clinicId,
    int $patientId,
    string $tipo,
    string $descripcion,
    string $fecha,
    ?string $analisisCategoria,
    ?string $estudiosJson,
    ?string $medicamentos,
    ?string $tratamiento,
    ?string $diagnostico,
    int $atendido,
    ?int $doctorId,
    ?int $createdByUserId
): int
{
    $pdo = db();
    medicalHistoryEnsureSchema($pdo);

    $stmt = $pdo->prepare('SELECT 1 FROM patients WHERE clinic_id = ? AND id = ?');
    $stmt->execute([$clinicId, $patientId]);
    if (!$stmt->fetchColumn()) {
        throw new RuntimeException('Paciente inválido');
    }

    $validTipos = ['interconsulta', 'analisis', 'medicamento', 'nota'];
    if (!in_array($tipo, $validTipos, true)) {
        throw new RuntimeException('Tipo inválido');
    }

    if ($doctorId !== null) {
        $stmt = $pdo->prepare('SELECT 1 FROM users WHERE clinic_id = ? AND id = ? AND role = "doctor"');
        $stmt->execute([$clinicId, $doctorId]);
        if (!$stmt->fetchColumn()) {
            throw new RuntimeException('Doctor inválido');
        }
    }

    $stmt = $pdo->prepare('
        INSERT INTO medical_history (clinic_id, patient_id, tipo, descripcion, fecha, analisis_categoria, estudios_json, medicamentos, tratamiento, diagnostico, atendido, doctor_id, created_by_user_id)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ');
    $stmt->execute([
        $clinicId,
        $patientId,
        $tipo,
        $descripcion,
        $fecha,
        $analisisCategoria,
        $estudiosJson,
        $medicamentos,
        $tratamiento,
        $diagnostico,
        $atendido,
        $doctorId,
        $createdByUserId,
    ]);
    return (int) $pdo->lastInsertId();
}
