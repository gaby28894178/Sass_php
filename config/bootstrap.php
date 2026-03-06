<?php

declare(strict_types=1);

ini_set('display_errors', getenv('APP_ENV') === 'production' ? '0' : '1');
error_reporting(E_ALL);

$tz = getenv('APP_TZ') ?: 'America/Argentina/Buenos_Aires';
if (is_string($tz) && $tz !== '') {
    date_default_timezone_set($tz);
}

if (!function_exists('str_contains')) {
    function str_contains(string $haystack, string $needle): bool
    {
        if ($needle === '') {
            return true;
        }
        return strpos($haystack, $needle) !== false;
    }
}

if (!function_exists('str_starts_with')) {
    function str_starts_with(string $haystack, string $needle): bool
    {
        if ($needle === '') {
            return true;
        }
        return substr($haystack, 0, strlen($needle)) === $needle;
    }
}

if (!function_exists('str_ends_with')) {
    function str_ends_with(string $haystack, string $needle): bool
    {
        if ($needle === '') {
            return true;
        }
        $len = strlen($needle);
        return substr($haystack, -$len) === $needle;
    }
}

function redactSensitive(string $text): string
{
    $patterns = [
        '/(PAYPAL_CLIENT_ID=)([^\s&]+)/i',
        '/(PAYPAL_CLIENT_SECRET=)([^\s&]+)/i',
        '/(client_secret=)([^&\s]+)/i',
        '/(signature=)([^&\s]+)/i',
        '/(password=)([^&\s]+)/i',
        '/(Authorization:\s*Basic\s+)([A-Za-z0-9+\/=]+)/i',
        '/(Authorization:\s*Bearer\s+)([A-Za-z0-9\-\._~\+\/]+=*)/i',
        '/(X-Auth-Token:\s*)([A-Za-z0-9\-\._~\+\/]+=*)/i',
    ];

    foreach ($patterns as $pattern) {
        $text = preg_replace($pattern, '$1[REDACTED]', $text) ?? $text;
    }

    if (strlen($text) > 600) {
        $text = substr($text, 0, 600) . '...';
    }

    return $text;
}

set_exception_handler(static function (Throwable $e): void {
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
    $isAjax = str_contains($uri, '/ajax/') || str_contains($uri, '/public/ajax/');

    if (!$isAjax) {
        throw $e;
    }

    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');

    $env = getenv('APP_ENV');
    $isProd = $env === 'production';

    $msg = 'Error del servidor';
    if ($e instanceof PDOException) {
        if (str_contains($e->getMessage(), 'Unknown database')) {
            $msg = 'La base de datos no existe. Importá config/schema.sql o creá la DB primero.';
        } else {
            $msg = 'Error de base de datos';
        }
    } elseif ($e instanceof RuntimeException && str_starts_with($e->getMessage(), 'Missing env var:')) {
        $msg = 'Falta configuración del sistema (.env / variables de entorno)';
    }

    $payload = ['ok' => false, 'error' => $msg];
    if (!$isProd) {
        $payload['detail'] = redactSensitive($e->getMessage());
    }

    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
});

register_shutdown_function(static function (): void {
    $err = error_get_last();
    if (!is_array($err)) {
        return;
    }

    $type = (int) ($err['type'] ?? 0);
    $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];
    if (!in_array($type, $fatalTypes, true)) {
        return;
    }

    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
    $isAjax = str_contains($uri, '/ajax/') || str_contains($uri, '/public/ajax/');
    if (!$isAjax) {
        return;
    }

    if (headers_sent()) {
        return;
    }

    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');

    $payload = ['ok' => false, 'error' => 'Error del servidor'];
    $env = getenv('APP_ENV');
    if ($env !== 'production') {
        $payload['detail'] = (string) ($err['message'] ?? 'Fatal error');
    }

    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
});

function loadDotEnv(string $filePath): void
{
    if (!is_file($filePath) || !is_readable($filePath)) {
        return;
    }

    $lines = file($filePath, FILE_IGNORE_NEW_LINES);
    if (!is_array($lines)) {
        return;
    }

    foreach ($lines as $line) {
        $line = trim((string) $line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        $pos = strpos($line, '=');
        if ($pos === false) {
            continue;
        }

        $key = trim(substr($line, 0, $pos));
        $value = trim(substr($line, $pos + 1));
        if ($key === '') {
            continue;
        }

        if ((str_starts_with($value, '"') && str_ends_with($value, '"')) || (str_starts_with($value, "'") && str_ends_with($value, "'"))) {
            $value = substr($value, 1, -1);
        }

        if (getenv($key) !== false) {
            continue;
        }

        putenv("{$key}={$value}");
        $_ENV[$key] = $value;
    }
}

loadDotEnv(__DIR__ . '/../.env');
loadDotEnv(__DIR__ . '/.env');

function env(string $key, ?string $default = null): ?string
{
    $value = getenv($key);
    if ($value === false) {
        return $default;
    }
    return $value;
}

function envRequired(string $key): string
{
    $value = env($key);
    if ($value === null || $value === '') {
        throw new RuntimeException("Missing env var: {$key}");
    }
    return $value;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = (string) env('DB_HOST', '127.0.0.1');
    $port = (int) env('DB_PORT', '4343');
    $name = (string) env('DB_NAME', 'multiclinica');
    $user = (string) env('DB_USER', 'root');
    $pass = (string) env('DB_PASS', '');
    $charset = (string) env('DB_CHARSET', 'utf8mb4');

    $opts = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    $connect = static function (string $dsn) use ($user, $pass, $opts): PDO {
        return new PDO($dsn, $user, $pass, $opts);
    };

    $collation = $charset === 'utf8mb4' ? 'utf8mb4_unicode_ci' : ($charset . '_unicode_ci');
    $safeDb = str_replace('`', '``', $name);

    try {
        $dsn = "mysql:host={$host};port={$port};dbname={$name};charset={$charset}";
        $pdo = $connect($dsn);
    } catch (PDOException $e) {
        $msg = $e->getMessage();
        $isMissingDb = str_contains($msg, 'Unknown database') || str_contains($msg, 'SQLSTATE[HY000] [1049]');
        if (!$isMissingDb) {
            throw $e;
        }
        $serverDsn = "mysql:host={$host};port={$port};charset={$charset}";
        $server = $connect($serverDsn);
        $server->exec("CREATE DATABASE IF NOT EXISTS `{$safeDb}` CHARACTER SET {$charset} COLLATE {$collation}");
        $dsn = "mysql:host={$host};port={$port};dbname={$name};charset={$charset}";
        $pdo = $connect($dsn);
    }

    $pdo->exec('
        CREATE TABLE IF NOT EXISTS clinics (
          id INT UNSIGNED NOT NULL AUTO_INCREMENT,
          nombre VARCHAR(120) NOT NULL,
          email VARCHAR(190) NOT NULL,
          password_hash VARCHAR(255) NOT NULL,
          paypal_subscription_id VARCHAR(64) NULL,
          plan_status ENUM("active","inactive","past_due") NOT NULL DEFAULT "inactive",
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id),
          UNIQUE KEY uq_clinics_email (email)
        ) ENGINE=InnoDB DEFAULT CHARSET=' . $charset . ' COLLATE=' . $collation . '
    ');

    $pdo->exec('
        CREATE TABLE IF NOT EXISTS users (
          id INT UNSIGNED NOT NULL AUTO_INCREMENT,
          clinic_id INT UNSIGNED NOT NULL,
          nombre VARCHAR(120) NOT NULL,
          email VARCHAR(190) NOT NULL,
          password_hash VARCHAR(255) NOT NULL,
          role ENUM("admin","doctor") NOT NULL,
          matricula VARCHAR(64) NULL,
          telefono VARCHAR(32) NULL,
          dni VARCHAR(32) NULL,
          especialidad VARCHAR(120) NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id),
          UNIQUE KEY uq_users_email (email),
          KEY idx_users_clinic_id (clinic_id),
          CONSTRAINT fk_users_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=' . $charset . ' COLLATE=' . $collation . '
    ');

    $pdo->exec('
        CREATE TABLE IF NOT EXISTS patients (
          id INT UNSIGNED NOT NULL AUTO_INCREMENT,
          clinic_id INT UNSIGNED NOT NULL,
          nombre VARCHAR(120) NOT NULL,
          dni VARCHAR(32) NOT NULL,
          telefono VARCHAR(32) NOT NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id),
          UNIQUE KEY uq_patients_clinic_dni (clinic_id, dni),
          KEY idx_patients_clinic_id (clinic_id),
          CONSTRAINT fk_patients_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=' . $charset . ' COLLATE=' . $collation . '
    ');

    $pdo->exec('
        CREATE TABLE IF NOT EXISTS medicines (
          id INT UNSIGNED NOT NULL AUTO_INCREMENT,
          clinic_id INT UNSIGNED NOT NULL,
          nombre VARCHAR(120) NOT NULL,
          descripcion TEXT NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id),
          KEY idx_medicines_clinic_id (clinic_id),
          CONSTRAINT fk_medicines_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=' . $charset . ' COLLATE=' . $collation . '
    ');

    $pdo->exec('
        CREATE TABLE IF NOT EXISTS appointments (
          id INT UNSIGNED NOT NULL AUTO_INCREMENT,
          clinic_id INT UNSIGNED NOT NULL,
          patient_id INT UNSIGNED NOT NULL,
          doctor_id INT UNSIGNED NOT NULL,
          fecha DATETIME NOT NULL,
          estado ENUM("pending","confirmed","cancelled","done") NOT NULL DEFAULT "pending",
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id),
          KEY idx_appt_clinic_id (clinic_id),
          KEY idx_appt_patient_id (patient_id),
          KEY idx_appt_doctor_id (doctor_id),
          KEY idx_appt_fecha (fecha),
          CONSTRAINT fk_appt_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE CASCADE,
          CONSTRAINT fk_appt_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
          CONSTRAINT fk_appt_doctor FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=' . $charset . ' COLLATE=' . $collation . '
    ');

    $pdo->exec('
        CREATE TABLE IF NOT EXISTS medical_history (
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
          KEY idx_medhist_doctor_id (doctor_id),
          CONSTRAINT fk_medhist_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE CASCADE,
          CONSTRAINT fk_medhist_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=' . $charset . ' COLLATE=' . $collation . '
    ');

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
        ) ENGINE=InnoDB DEFAULT CHARSET=' . $charset . ' COLLATE=' . $collation . '
    ');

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
        ) ENGINE=InnoDB DEFAULT CHARSET=' . $charset . ' COLLATE=' . $collation . '
    ');

    return $pdo;
}
