CREATE DATABASE IF NOT EXISTS multiclinica CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE multiclinica;

CREATE TABLE IF NOT EXISTS clinics (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  paypal_subscription_id VARCHAR(64) NULL,
  plan_status ENUM('active','inactive','past_due') NOT NULL DEFAULT 'inactive',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_clinics_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS clinic_payments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinic_id INT UNSIGNED NOT NULL,
  year SMALLINT UNSIGNED NOT NULL,
  month TINYINT UNSIGNED NOT NULL,
  status ENUM('pending','paid','failed') NOT NULL DEFAULT 'pending',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinic_id INT UNSIGNED NOT NULL,
  nombre VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','doctor') NOT NULL,
  matricula VARCHAR(64) NULL,
  telefono VARCHAR(32) NULL,
  dni VARCHAR(32) NULL,
  especialidad VARCHAR(120) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_clinic_id (clinic_id),
  CONSTRAINT fk_users_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS medicines (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinic_id INT UNSIGNED NOT NULL,
  nombre VARCHAR(120) NOT NULL,
  descripcion TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_medicines_clinic_id (clinic_id),
  CONSTRAINT fk_medicines_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS medical_history (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinic_id INT UNSIGNED NOT NULL,
  patient_id INT UNSIGNED NOT NULL,
  descripcion TEXT NOT NULL,
  fecha DATETIME NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_medhist_clinic_id (clinic_id),
  KEY idx_medhist_patient_id (patient_id),
  CONSTRAINT fk_medhist_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE CASCADE,
  CONSTRAINT fk_medhist_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS appointments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinic_id INT UNSIGNED NOT NULL,
  patient_id INT UNSIGNED NOT NULL,
  doctor_id INT UNSIGNED NOT NULL,
  fecha DATETIME NOT NULL,
  estado ENUM('pending','confirmed','cancelled','done') NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_appt_clinic_id (clinic_id),
  KEY idx_appt_patient_id (patient_id),
  KEY idx_appt_doctor_id (doctor_id),
  KEY idx_appt_fecha (fecha),
  CONSTRAINT fk_appt_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE CASCADE,
  CONSTRAINT fk_appt_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
  CONSTRAINT fk_appt_doctor FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
