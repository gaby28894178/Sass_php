<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/bootstrap.php';

function clinicCreate(string $nombre, string $email, string $passwordHash): int
{
    $pdo = db();
    $stmt = $pdo->prepare('INSERT INTO clinics (nombre, email, password_hash, plan_status) VALUES (?, ?, ?, ?)');
    $stmt->execute([$nombre, $email, $passwordHash, 'inactive']);
    return (int) $pdo->lastInsertId();
}

function clinicFindByEmail(string $email): ?array
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT * FROM clinics WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function clinicSetPaypalSubscription(int $clinicId, string $subscriptionId, string $planStatus): void
{
    $pdo = db();
    $stmt = $pdo->prepare('UPDATE clinics SET paypal_subscription_id = ?, plan_status = ? WHERE id = ?');
    $stmt->execute([$subscriptionId, $planStatus, $clinicId]);
}

function clinicSetPlanStatusBySubscription(string $subscriptionId, string $planStatus): void
{
    $pdo = db();
    $stmt = $pdo->prepare('UPDATE clinics SET plan_status = ? WHERE paypal_subscription_id = ?');
    $stmt->execute([$planStatus, $subscriptionId]);
}

function usersEnsureDoctorSchema(PDO $pdo): void
{
    $checks = [
        'matricula' => 'ALTER TABLE users ADD COLUMN matricula VARCHAR(64) NULL',
        'telefono' => 'ALTER TABLE users ADD COLUMN telefono VARCHAR(32) NULL',
        'dni' => 'ALTER TABLE users ADD COLUMN dni VARCHAR(32) NULL',
        'especialidad' => 'ALTER TABLE users ADD COLUMN especialidad VARCHAR(120) NULL',
    ];

    $existsStmt = $pdo->prepare('
        SELECT 1
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = "users"
          AND COLUMN_NAME = ?
        LIMIT 1
    ');

    foreach ($checks as $col => $ddl) {
        $existsStmt->execute([$col]);
        $exists = (bool) $existsStmt->fetchColumn();
        if ($exists) {
            continue;
        }
        $pdo->exec($ddl);
    }
}

function userCreate(int $clinicId, string $nombre, string $email, string $passwordHash, string $role): int
{
    $pdo = db();
    $stmt = $pdo->prepare('INSERT INTO users (clinic_id, nombre, email, password_hash, role) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$clinicId, $nombre, $email, $passwordHash, $role]);
    return (int) $pdo->lastInsertId();
}

function doctorCreate(int $clinicId, string $nombre, string $matricula, string $telefono, string $dni, string $email, string $especialidad): int
{
    $pdo = db();
    usersEnsureDoctorSchema($pdo);

    $stmt = $pdo->prepare('SELECT 1 FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    if ($stmt->fetchColumn()) {
        throw new RuntimeException('Ya existe un usuario con ese email');
    }

    $randomPassword = bin2hex(random_bytes(18));
    $hash = password_hash($randomPassword, PASSWORD_BCRYPT);
    if ($hash === false) {
        throw new RuntimeException('Error al procesar la contraseña');
    }

    $stmt = $pdo->prepare('
        INSERT INTO users (clinic_id, nombre, email, password_hash, role, matricula, telefono, dni, especialidad)
        VALUES (?, ?, ?, ?, "doctor", ?, ?, ?, ?)
    ');
    $stmt->execute([$clinicId, $nombre, $email, $hash, $matricula, $telefono, $dni, $especialidad]);
    return (int) $pdo->lastInsertId();
}

function doctorUpdate(int $clinicId, int $id, string $nombre, string $matricula, string $telefono, string $dni, string $email, string $especialidad): void
{
    $pdo = db();
    usersEnsureDoctorSchema($pdo);

    $stmt = $pdo->prepare('SELECT 1 FROM users WHERE clinic_id = ? AND id = ? AND role = "doctor"');
    $stmt->execute([$clinicId, $id]);
    if (!$stmt->fetchColumn()) {
        throw new RuntimeException('Médico inválido');
    }

    $stmt = $pdo->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ? LIMIT 1');
    $stmt->execute([$email, $id]);
    if ($stmt->fetchColumn()) {
        throw new RuntimeException('Ya existe un usuario con ese email');
    }

    $stmt = $pdo->prepare('
        UPDATE users
        SET nombre = ?, email = ?, matricula = ?, telefono = ?, dni = ?, especialidad = ?
        WHERE clinic_id = ? AND id = ? AND role = "doctor"
    ');
    $stmt->execute([$nombre, $email, $matricula, $telefono, $dni, $especialidad, $clinicId, $id]);
}

function doctorDelete(int $clinicId, int $id): void
{
    $pdo = db();
    $stmt = $pdo->prepare('DELETE FROM users WHERE clinic_id = ? AND id = ? AND role = "doctor"');
    $stmt->execute([$clinicId, $id]);
}

function userFindByEmail(string $email): ?array
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function userFindDoctorsByClinic(int $clinicId): array
{
    $pdo = db();
    usersEnsureDoctorSchema($pdo);
    $stmt = $pdo->prepare('
        SELECT id, nombre, email, role, matricula, telefono, dni, especialidad
        FROM users
        WHERE clinic_id = ? AND role = "doctor"
        ORDER BY nombre ASC
    ');
    $stmt->execute([$clinicId]);
    return $stmt->fetchAll() ?: [];
}

function userFindByIdInClinic(int $clinicId, int $userId): ?array
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT id, clinic_id, nombre, email, role FROM users WHERE clinic_id = ? AND id = ? LIMIT 1');
    $stmt->execute([$clinicId, $userId]);
    $row = $stmt->fetch();
    return $row ?: null;
}
