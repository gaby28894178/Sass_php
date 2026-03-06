<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/bootstrap.php';

function paypalEventLog(int $clinicId, ?string $subscriptionId, string $eventType, ?string $paypalEventId, ?string $resourceId, ?string $status, array $payload): void
{
    $env = (string) env('APP_ENV', 'local');
    try {
        $pdo = db();
    } catch (Throwable $e) {
        if ($env === 'production') {
            throw $e;
        }
        return;
    }
    $stmt = $pdo->prepare('
        INSERT IGNORE INTO paypal_events (clinic_id, paypal_subscription_id, paypal_event_id, event_type, resource_id, status, payload)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ');
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        $json = '{}';
    }
    $args = [
        $clinicId,
        $subscriptionId,
        $paypalEventId,
        $eventType,
        $resourceId,
        $status,
        $json,
    ];

    try {
        $stmt->execute($args);
        return;
    } catch (Throwable $e) {
        if ($env === 'production') {
            throw $e;
        }
        $code = (string) ($e->getCode() ?? '');
        if ($code !== '42S02') {
            throw $e;
        }
    }

    $pdo->exec('
        CREATE TABLE IF NOT EXISTS paypal_events (
          id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
          clinic_id INT UNSIGNED NOT NULL,
          paypal_subscription_id VARCHAR(64) NULL,
          paypal_event_id VARCHAR(64) NULL,
          event_type VARCHAR(120) NOT NULL,
          resource_id VARCHAR(64) NULL,
          status VARCHAR(32) NULL,
          payload LONGTEXT NOT NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id),
          UNIQUE KEY uq_paypal_events_event_id (paypal_event_id),
          KEY idx_paypal_events_clinic_id (clinic_id),
          KEY idx_paypal_events_subscription_id (paypal_subscription_id),
          CONSTRAINT fk_paypal_events_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ');

    $stmt = $pdo->prepare('
        INSERT IGNORE INTO paypal_events (clinic_id, paypal_subscription_id, paypal_event_id, event_type, resource_id, status, payload)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ');
    $stmt->execute($args);
}

function paypalEventsListByClinic(int $clinicId, int $limit = 50): array
{
    $env = (string) env('APP_ENV', 'local');
    try {
        $pdo = db();
    } catch (Throwable $e) {
        if ($env === 'production') {
            throw $e;
        }
        return [];
    }
    $limit = max(1, min(200, $limit));
    $stmt = $pdo->prepare('
        SELECT id, paypal_subscription_id, paypal_event_id, event_type, resource_id, status, created_at
        FROM paypal_events
        WHERE clinic_id = ?
        ORDER BY id DESC
        LIMIT ' . $limit . '
    ');
    try {
        $stmt->execute([$clinicId]);
        return $stmt->fetchAll() ?: [];
    } catch (Throwable $e) {
        if ($env === 'production') {
            throw $e;
        }
        $code = (string) ($e->getCode() ?? '');
        if ($code !== '42S02') {
            throw $e;
        }

        return [];
    }
}

function clinicPaymentsEnsureNext12(int $clinicId, ?string $subscriptionId, ?string $startTime = null): void
{
    $env = (string) env('APP_ENV', 'local');
    try {
        $pdo = db();
    } catch (Throwable $e) {
        if ($env === 'production') {
            throw $e;
        }
        return;
    }

    clinicPaymentsEnsureSchema($pdo, $env);

    $start = null;
    if ($startTime) {
        try {
            $start = new DateTimeImmutable($startTime);
        } catch (Throwable $e) {
            $start = null;
        }
    }
    if (!$start) {
        $start = new DateTimeImmutable('now');
    }

    $periods = [];
    for ($i = 0; $i < 12; $i++) {
        $d = $start->modify('first day of this month')->modify('+' . $i . ' month');
        $periods[] = [(int) $d->format('Y'), (int) $d->format('n')];
    }

    $sql = 'INSERT IGNORE INTO clinic_payments (clinic_id, year, month, status, paypal_subscription_id) VALUES ';
    $args = [];
    $rows = [];
    foreach ($periods as [$year, $month]) {
        $rows[] = '(?, ?, ?, ?, ?)';
        $args[] = $clinicId;
        $args[] = $year;
        $args[] = $month;
        $args[] = 'pending';
        $args[] = $subscriptionId;
    }
    $sql .= implode(', ', $rows);

    try {
        $pdo->prepare($sql)->execute($args);
        return;
    } catch (Throwable $e) {
        if ($env === 'production') {
            throw $e;
        }
        $code = (string) ($e->getCode() ?? '');
        if ($code !== '42S02') {
            throw $e;
        }
    }

    clinicPaymentsEnsureSchema($pdo, $env);
    $pdo->prepare($sql)->execute($args);
}

function clinicPaymentsMarkStatus(int $clinicId, int $year, int $month, string $status, ?string $subscriptionId, ?string $paypalEventId, ?string $resourceId, ?string $paidAt): void
{
    $env = (string) env('APP_ENV', 'local');
    try {
        $pdo = db();
    } catch (Throwable $e) {
        if ($env === 'production') {
            throw $e;
        }
        return;
    }

    clinicPaymentsEnsureSchema($pdo, $env);

    try {
        $pdo->prepare('
            INSERT INTO clinic_payments (clinic_id, year, month, status, paid_at, paypal_subscription_id, paypal_event_id, resource_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
              status = VALUES(status),
              paid_at = VALUES(paid_at),
              paypal_subscription_id = VALUES(paypal_subscription_id),
              paypal_event_id = VALUES(paypal_event_id),
              resource_id = VALUES(resource_id)
        ')->execute([$clinicId, $year, $month, $status, $paidAt, $subscriptionId, $paypalEventId, $resourceId]);

        if ($status === 'paid') {
            try {
                $pdo->prepare('UPDATE clinics SET plan_status = "active" WHERE id = ? AND plan_status <> "active"')->execute([$clinicId]);
            } catch (Throwable $e) {
                if ($env === 'production') {
                    throw $e;
                }
            }
        }
        return;
    } catch (Throwable $e) {
        if ($env === 'production') {
            throw $e;
        }
        $code = (string) ($e->getCode() ?? '');
        if ($code !== '42S02') {
            throw $e;
        }
    }

    clinicPaymentsEnsureSchema($pdo, $env);
    $pdo->prepare('
        INSERT INTO clinic_payments (clinic_id, year, month, status, paid_at, paypal_subscription_id, paypal_event_id, resource_id)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
          status = VALUES(status),
          paid_at = VALUES(paid_at),
          paypal_subscription_id = VALUES(paypal_subscription_id),
          paypal_event_id = VALUES(paypal_event_id),
          resource_id = VALUES(resource_id)
    ')->execute([$clinicId, $year, $month, $status, $paidAt, $subscriptionId, $paypalEventId, $resourceId]);

    if ($status === 'paid') {
        try {
            $pdo->prepare('UPDATE clinics SET plan_status = "active" WHERE id = ? AND plan_status <> "active"')->execute([$clinicId]);
        } catch (Throwable $e) {
            if ($env === 'production') {
                throw $e;
            }
        }
    }
}

function clinicPaymentsListByClinic(int $clinicId, int $limit = 12): array
{
    $env = (string) env('APP_ENV', 'local');
    try {
        $pdo = db();
    } catch (Throwable $e) {
        if ($env === 'production') {
            throw $e;
        }
        return [];
    }

    clinicPaymentsEnsureSchema($pdo, $env);

    $limit = max(1, min(120, $limit));
    $stmt = $pdo->prepare('
        SELECT id, year, month, status, paid_at, paypal_subscription_id, paypal_event_id, resource_id, created_at
        FROM clinic_payments
        WHERE clinic_id = ?
        ORDER BY year DESC, month DESC, id DESC
        LIMIT ' . $limit . '
    ');

    try {
        $stmt->execute([$clinicId]);
        return $stmt->fetchAll() ?: [];
    } catch (Throwable $e) {
        if ($env === 'production') {
            throw $e;
        }
        $code = (string) ($e->getCode() ?? '');
        if ($code !== '42S02') {
            throw $e;
        }
        return [];
    }
}

function clinicPaymentsEnsureSchema(PDO $pdo, string $env): void
{
    try {
        $pdo->query('SELECT 1 FROM clinic_payments LIMIT 1');
    } catch (Throwable $e) {
        $code = (string) ($e->getCode() ?? '');
        if ($code !== '42S02') {
            if ($env === 'production') {
                throw $e;
            }
            return;
        }
        $pdo->exec('
            CREATE TABLE IF NOT EXISTS clinic_payments (
              id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
              clinic_id INT UNSIGNED NOT NULL,
              year SMALLINT UNSIGNED NOT NULL,
              month TINYINT UNSIGNED NOT NULL,
              status ENUM("pending","paid","failed") NOT NULL DEFAULT "pending",
              paid_at DATETIME NULL,
              paypal_subscription_id VARCHAR(64) NULL,
              paypal_event_id VARCHAR(64) NULL,
              resource_id VARCHAR(64) NULL,
              created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (id),
              UNIQUE KEY uq_clinic_payments_period (clinic_id, year, month),
              KEY idx_clinic_payments_clinic_id (clinic_id),
              KEY idx_clinic_payments_subscription_id (paypal_subscription_id),
              CONSTRAINT fk_clinic_payments_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
        return;
    }

    $checks = [
        'paid_at' => 'ALTER TABLE clinic_payments ADD COLUMN paid_at DATETIME NULL',
        'paypal_subscription_id' => 'ALTER TABLE clinic_payments ADD COLUMN paypal_subscription_id VARCHAR(64) NULL',
        'paypal_event_id' => 'ALTER TABLE clinic_payments ADD COLUMN paypal_event_id VARCHAR(64) NULL',
        'resource_id' => 'ALTER TABLE clinic_payments ADD COLUMN resource_id VARCHAR(64) NULL',
    ];

    foreach ($checks as $col => $ddl) {
        try {
            $stmt = $pdo->prepare('SHOW COLUMNS FROM clinic_payments LIKE ?');
            $stmt->execute([$col]);
            $row = $stmt->fetch();
            if (!$row) {
                $pdo->exec($ddl);
            }
        } catch (Throwable $e) {
            if ($env === 'production') {
                throw $e;
            }
        }
    }

    try {
        $stmt = $pdo->prepare('
            SELECT 1
            FROM INFORMATION_SCHEMA.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = "clinic_payments"
              AND INDEX_NAME = "uq_clinic_payments_period"
            LIMIT 1
        ');
        $stmt->execute();
        $hasUnique = (bool) $stmt->fetchColumn();

        if (!$hasUnique) {
            try {
                $pdo->exec('
                    DELETE FROM clinic_payments
                    WHERE id NOT IN (
                        SELECT keep_id FROM (
                            SELECT COALESCE(MAX(CASE WHEN status = "paid" THEN id END), MAX(id)) AS keep_id
                            FROM clinic_payments
                            GROUP BY clinic_id, year, month
                        ) t
                    )
                ');
            } catch (Throwable $e) {
                if ($env === 'production') {
                    throw $e;
                }
            }

            try {
                $pdo->exec('ALTER TABLE clinic_payments ADD UNIQUE KEY uq_clinic_payments_period (clinic_id, year, month)');
            } catch (Throwable $e) {
                if ($env === 'production') {
                    throw $e;
                }
            }
        }
    } catch (Throwable $e) {
        if ($env === 'production') {
            throw $e;
        }
    }
}
