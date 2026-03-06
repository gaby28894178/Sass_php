# Sass_php

SaaS multi-clínica en PHP + MySQL con JWT, control de plan/pagos, y panel web (Bootstrap).

## Casos de uso

- Registrar una clínica (crea clínica + usuario admin).
- Iniciar sesión y operar con datos por clínica (multi-tenant por `clinic_id`).
- Gestionar pacientes (alta/edición/baja) y ver historia clínica.
- Gestionar turnos y notificar por WhatsApp (si está configurado).
- Restringir creación/edición/borrado si el plan está inactivo o el mes está impago.
- Ver pagos del período y sincronizar el estado del plan.
- Limpiar datos de la clínica (admin) incluyendo pagos y regeneración de períodos.

## Requisitos

- PHP 8.x (extensión `pdo_mysql`)
- MySQL 8.x / MariaDB compatible
- Apache/Nginx (docroot a `public/`) o servidor embebido de PHP

## Configuración

El proyecto lee variables de entorno (ver `.env.example` y [config.php](file:///c:/xampp/htdocs/Multi_clinica/config/config.php)).

Mínimo:
- `APP_ENV`
- `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`
- `JWT_SECRET`

Opcional:
- PayPal: `PAYPAL_MODE`, `PAYPAL_CLIENT_ID`, `PAYPAL_CLIENT_SECRET`, `PAYPAL_WEBHOOK_ID`
- WhatsApp: `WHATSAPP_TOKEN`, `WHATSAPP_PHONE_NUMBER_ID`

## Base de datos

- Esquema: [schema.sql](file:///c:/xampp/htdocs/Multi_clinica/config/schema.sql)
- Regla: todas las tablas operativas filtran por `clinic_id`.

## Ejecutar en local

Con PHP embebido:

```bash
php -S 127.0.0.1:8000 -t public
```

Abrir:
- `http://127.0.0.1:8000/`

## Rutas de la app

UI:
- `/` → [public/index.php](file:///c:/xampp/htdocs/Multi_clinica/public/index.php)

Callbacks por querystring (los maneja el frontend):
- `/?paypal=success` y `/?paypal=cancel`
- `/?paypal=advance_success&token=...` y `/?paypal=advance_cancel`

API JSON (se consumen desde `public/assets/app.js`):
- `/ajax/*` → wrappers en [public/ajax](file:///c:/xampp/htdocs/Multi_clinica/public/ajax) que redirigen a [ajax](file:///c:/xampp/htdocs/Multi_clinica/ajax)
- Webhook PayPal: `POST /ajax/paypal/webhook.php`

## Endpoints principales (AJAX)

- `POST /ajax/register_clinic.php`
- `POST /ajax/login.php`
- `GET/POST/PUT/DELETE /ajax/patients.php`
- `GET/POST/PUT/DELETE /ajax/appointments.php`
- `GET/POST/PUT/DELETE /ajax/doctors.php`
- `GET /ajax/paypal/events.php`
- `POST /ajax/paypal/webhook.php`
- `GET /ajax/me.php` (estado de usuario/clínica)
- `POST /ajax/me.php` con `{ action: "reset_db", confirm: "BORRAR" }` (admin)

## Documentación completa

Ver: [DOCUMENTACION.md](file:///c:/xampp/htdocs/Multi_clinica/DOCUMENTACION.md)
