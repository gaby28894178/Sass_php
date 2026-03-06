# SaaS Multi-Clínica (PHP + MySQL + JWT + PayPal + WhatsApp)

## 1) Requisitos

- Servidor web (Apache o Nginx) con docroot apuntando a `public/`
- PHP 8.x
- MySQL 8.x (o MariaDB compatible)
- Extensiones PHP: `pdo_mysql`
- Recomendado: HTTPS (para JWT y webhooks)

## 2) Base de datos

1. Crear la base e importar el esquema:
   - Archivo: `config/schema.sql`
2. Confirmar que las tablas quedaron creadas:
   - `clinics`, `users`, `patients`, `appointments`, `medical_history`, `medicines`

Regla multi-tenant:
- Todas las consultas deben filtrar por `clinic_id`.

## 3) Variables de entorno (configuración)

El proyecto lee la configuración desde variables de entorno (ver `config/config.php`).

### Mínimo para el MVP

- `APP_ENV` = `production` o `local`
- `DB_HOST` = `127.0.0.1`
- `DB_PORT` = `3306`
- `DB_NAME` = `multiclinica`
- `DB_USER` = usuario MySQL
- `DB_PASS` = password MySQL
- `JWT_SECRET` = string largo y aleatorio
- `JWT_ISSUER` = `multiclinica` (opcional)
- `JWT_TTL_SECONDS` = `3600` (opcional)

### PayPal (suscripción)

- `PAYPAL_MODE` = `sandbox` o `live`
- `PAYPAL_CLIENT_ID`
- `PAYPAL_CLIENT_SECRET`
- `PAYPAL_PLAN_ID` (Plan mensual creado en PayPal)
- `PAYPAL_WEBHOOK_ID` (ID del webhook registrado en PayPal)

### WhatsApp Cloud API

- `WHATSAPP_TOKEN` (token de Meta/WhatsApp Cloud)
- `WHATSAPP_PHONE_NUMBER_ID` (Phone Number ID del número verificado)

## 4) Estructura del proyecto

- `config/` configuración y conexión DB
- `models/` acceso a datos (PDO + prepared statements)
- `middleware/` JWT + validaciones
- `ajax/` endpoints JSON (API)
- `public/` UI (Bootstrap) y assets

Nota: para simplificar, en `public/ajax/` hay “wrappers” que redirigen a `ajax/` para que las rutas queden:
- `/ajax/login.php`
- `/ajax/patients.php`
- `/ajax/paypal/webhook.php`

## 5) Flujo de registro y login

### Registro de clínica

- Endpoint: `POST /ajax/register_clinic.php`
- Crea:
  - `clinics.plan_status = inactive`
  - `users` con role `admin` (mismo email y password)

### Login JWT

- Endpoint: `POST /ajax/login.php`
- Devuelve:
  - `token` (JWT)
  - `plan_status`
  - datos del usuario y clínica

El frontend guarda el token en `localStorage`.

## 6) Seguridad (MVP)

- Passwords con `password_hash` / `password_verify`
- SQL con prepared statements
- JWT HS256 con expiración (`exp`)
- Endpoints protegidos:
  - validan JWT
  - verifican que la clínica exista
  - verifican `plan_status = active` en endpoints de datos

## 7) CRUD (AJAX)

### Pacientes

- `GET /ajax/patients.php` lista
- `POST /ajax/patients.php` crea
- `PUT /ajax/patients.php?id=ID` actualiza
- `DELETE /ajax/patients.php?id=ID` borra

### Turnos

- `GET /ajax/appointments.php` lista
- `POST /ajax/appointments.php` crea
- `DELETE /ajax/appointments.php?id=ID` borra

## 8) PayPal (suscripción mensual)

### Crear suscripción (desde el sistema)

- Endpoint: `POST /ajax/paypal/create_subscription.php`
- Devuelve `approve_url` para redirigir a PayPal y completar el pago.

### Webhook

- Endpoint: `POST /ajax/paypal/webhook.php`
- Verifica la firma con PayPal (`verify-webhook-signature`).
- Actualiza `clinics.plan_status` según eventos:
  - activada => `active`
  - pago fallido/suspendida => `past_due`
  - cancelada/expirada => `inactive`

Configurar el webhook en PayPal apuntando a:
- `https://TU_DOMINIO/ajax/paypal/webhook.php`

## 9) WhatsApp (envío de turnos)

Al crear un turno (`POST /ajax/appointments.php`), si WhatsApp está configurado:
- Busca paciente y doctor
- Envía un mensaje de texto automático al número del paciente

Recomendación:
- Guardar `patients.telefono` en formato E.164 (ej: `54911XXXXXXXX`).

## 10) Pantallas (responsive)

UI principal:
- `public/index.php`
- Bootstrap 5 + offcanvas sidebar para mobile
- Tablas con `table-responsive`
- Modales para alta/edición

