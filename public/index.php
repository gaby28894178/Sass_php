<?php
declare(strict_types=1);
?>

<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Multi Clínica</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="assets/app.css" rel="stylesheet">
</head>
<body class="bg-light">
  <nav class="navbar navbar-expand-lg navbar-dark bg-primary app-navbar">
    <div class="container-fluid app-navbar-inner">
      <div class="d-flex align-items-center gap-1">
        <img src="LogoSass.png" alt="Logo" style="width:80px;height:80px;border-radius:20%;border:2px solid #fff;background:#fff;padding:2px;">
        <a class="navbar-brand fw-semibold mb-0" href="./">Multi Clínica</a>
      </div>
      <div class="d-flex gap-2 align-items-center ms-auto">
        <span id="navUser" class="navbar-text text-white-50 d-none d-lg-inline"></span>
        <button class="navbar-toggler" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-controls="sidebar" aria-label="Menú">
          <span class="navbar-toggler-icon"></span>
        </button>
      </div>
    </div>
  </nav>

  <div class="container-fluid py-3">
    <div id="alertBox" class="alert d-none" role="alert"></div>

    <div id="viewAuth" class="row justify-content-center">
      <div class="col-12 col-md-6 col-lg-4">
        <div class="card shadow-sm">
          <div class="card-body">
            <ul class="nav nav-pills mb-3" role="tablist">
              <li class="nav-item" role="presentation">
                <button class="nav-link active" id="tabLogin" data-bs-toggle="pill" data-bs-target="#paneLogin" type="button" role="tab">Login</button>
              </li>
              <li class="nav-item" role="presentation">
                <button class="nav-link" id="tabRegister" data-bs-toggle="pill" data-bs-target="#paneRegister" type="button" role="tab">Registro</button>
              </li>
            </ul>

            <div class="tab-content">
              <div class="tab-pane fade show active" id="paneLogin" role="tabpanel" aria-labelledby="tabLogin">
                <form id="formLogin" class="vstack gap-2">
                  <div>
                    <label class="form-label">Email</label>
                    <input class="form-control" name="email" type="email" autocomplete="email" required>
                  </div>
                  <div>
                    <label class="form-label">Contraseña</label>
                    <div class="input-group">
                      <input id="loginPassword" class="form-control" name="password" type="password" autocomplete="current-password" required minlength="8">
                      <button class="btn btn-outline-secondary" type="button" data-toggle-password="loginPassword">Ver</button>
                    </div>
                  </div>
                  <button class="btn btn-primary w-100" type="submit">Entrar</button>
                </form>
              </div>
              <div class="tab-pane fade" id="paneRegister" role="tabpanel" aria-labelledby="tabRegister">
                <form id="formRegister" class="vstack gap-2">
                  <div>
                    <label class="form-label">Nombre de la clínica</label>
                    <input class="form-control" name="nombre" type="text" autocomplete="organization" required>
                  </div>
                  <div>
                    <label class="form-label">Email</label>
                    <input class="form-control" name="email" type="email" autocomplete="email" required>
                  </div>
                  <div>
                    <label class="form-label">Contraseña</label>
                    <div class="input-group">
                      <input id="registerPassword" class="form-control" name="password" type="password" autocomplete="new-password" required minlength="8">
                      <button class="btn btn-outline-secondary" type="button" data-toggle-password="registerPassword">Ver</button>
                    </div>
                  </div>
                  <button class="btn btn-success w-100" type="submit">Crear cuenta</button>
                  <div class="text-muted small">
                    Luego podés activar el plan mensual.
                  </div>
                </form>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div id="viewApp" class="row g-3 d-none">
      <div class="col-12 col-lg-3 col-xl-2">
        <div class="offcanvas-lg offcanvas-start" tabindex="-1" id="sidebar">
          <div class="offcanvas-header">
            <h5 class="offcanvas-title">Menú</h5>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#sidebar" aria-label="Cerrar"></button>
          </div>
          <div class="offcanvas-body">
            <div class="sidebar-panel">
              <div class="sidebar-meta">
                <div id="clinicName" class="fw-semibold"></div>
                <div id="planStatus" class="text-muted small"></div>
                <button id="btnActivatePlan" class="btn btn-warning btn-sm mt-2 d-none w-100" type="button">Activar plan</button>
                <button id="btnLogout" class="btn btn-outline-danger btn-sm mt-2 d-none w-100" type="button">Salir</button>
              </div>

              <div class="list-group sidebar-nav mt-3">
                <button class="list-group-item list-group-item-action active" data-view="dashboard" type="button">
                  <span class="nav-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                      <path d="M8 4a.5.5 0 0 1 .5.5v4.793l2.146 2.147a.5.5 0 0 1-.708.707l-2.292-2.293A.5.5 0 0 1 7.5 9.5v-5A.5.5 0 0 1 8 4z"/>
                      <path d="M8 16A8 8 0 1 0 8 0a8 8 0 0 0 0 16zm0-1A7 7 0 1 1 8 1a7 7 0 0 1 0 14z"/>
                    </svg>
                  </span>
                  <span>Dashboard</span>
                </button>
                <button class="list-group-item list-group-item-action" data-view="patients" type="button">
                  <span class="nav-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                      <path d="M8 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6z"/>
                      <path d="M14 14s-1-4-6-4-6 4-6 4 1 1 6 1 6-1 6-1z"/>
                    </svg>
                  </span>
                  <span>Pacientes</span>
                </button>
                <button class="list-group-item list-group-item-action" data-view="appointments" type="button">
                  <span class="nav-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                      <path d="M3.5 0a.5.5 0 0 1 .5.5V1h8V.5a.5.5 0 0 1 1 0V1h1a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2V3a2 2 0 0 1 2-2h1V.5a.5.5 0 0 1 .5-.5zM1 4v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V4H1z"/>
                    </svg>
                  </span>
                  <span>Turnos</span>
                </button>
                <button class="list-group-item list-group-item-action" data-view="doctors" type="button">
                  <span class="nav-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                      <path d="M8 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6z"/>
                      <path d="M14 14s-1-4-6-4-6 4-6 4 1 1 6 1 6-1 6-1z"/>
                      <path d="M6.5 2.5a.5.5 0 0 1 .5-.5h2a.5.5 0 0 1 .5.5V3h.5a.5.5 0 0 1 0 1H9v.5a.5.5 0 0 1-1 0V4h-.5a.5.5 0 0 1 0-1H8v-.5a.5.5 0 0 1-.5-.5z"/>
                    </svg>
                  </span>
                  <span>Médicos</span>
                </button>
                <button class="list-group-item list-group-item-action" data-view="payments" type="button">
                  <span class="nav-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                      <path d="M0 4a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2V4zm2-1a1 1 0 0 0-1 1v1h14V4a1 1 0 0 0-1-1H2z"/>
                      <path d="M0 7v5a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1V7H0z"/>
                      <path d="M3 10.5a.5.5 0 0 1 .5-.5h2a.5.5 0 0 1 0 1h-2a.5.5 0 0 1-.5-.5z"/>
                    </svg>
                  </span>
                  <span>Pagos</span>
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="col-12 col-lg-9 col-xl-10">
        <div id="panelDashboard" class="card shadow-sm">
          <div class="card-header d-flex flex-wrap gap-2 align-items-center justify-content-between">
            <div class="fw-semibold">Dashboard</div>
            <div class="d-flex gap-2">
              <button id="btnActivatePlanDash" class="btn btn-warning btn-sm d-none" type="button">Activar plan</button>
            </div>
          </div>
          <div class="card-body">
            <div class="row g-3">
              <div class="col-12 col-lg-4">
                <div class="border rounded-3 p-3 bg-white">
                  <div class="text-muted small">Clínica</div>
                  <div id="dashClinic" class="fw-semibold"></div>
                </div>
              </div>
              <div class="col-12 col-lg-4">
                <div class="border rounded-3 p-3 bg-white">
                  <div class="text-muted small">Plan</div>
                  <div id="dashPlan" class="fw-semibold"></div>
                </div>
              </div>
              <div class="col-12 col-lg-4">
                <div class="border rounded-3 p-3 bg-white">
                  <div class="text-muted small">Resumen</div>
                  <div class="fw-semibold">
                    <div><span id="dashPatientsCount">0</span> pacientes</div>
                    <div><span id="dashAppointmentsCount">0</span> turnos</div>
                    <div><span id="dashDoctorsCount">0</span> médicos</div>
                    <div><span id="dashPaymentsCount">0</span> pagos</div>
                  </div>
                </div>
              </div>
            </div>
            <div class="row g-3 mt-0">
              <div class="col-12 col-lg-4">
                <div class="dash-clock border rounded-3 p-3">
                  <div class="text-muted small">Hora</div>
                  <div id="dashClockTime" class="dash-clock-time">--:--:--</div>
                  <div id="dashClockDate" class="dash-clock-date"></div>
                </div>
              </div>
              <div class="col-12 col-lg-4">
                <div class="border rounded-3 p-3 bg-white">
                  <div class="d-flex align-items-center justify-content-between gap-2">
                    <div class="fw-semibold">Turnos por día</div>
                    <div class="text-muted small">Próx. 7 días</div>
                  </div>
                  <div id="dashApptDays" class="mt-2"></div>
                </div>
              </div>
              <div class="col-12 col-lg-4">
                <div class="border rounded-3 p-3 bg-white">
                  <div class="d-flex align-items-center justify-content-between gap-2">
                    <div class="fw-semibold">Médicos</div>
                    <div class="text-muted small"><span id="dashDoctorsCount2">0</span></div>
                  </div>
                  <div id="dashDoctorsList" class="mt-2"></div>
                </div>
              </div>
            </div>
            <div id="dashHint" class="mt-3 text-muted small"></div>
          </div>
        </div>

        <div id="panelPatients" class="card shadow-sm d-none">
          <div class="card-header d-flex flex-wrap gap-2 align-items-center justify-content-between">
            <ul class="nav nav-tabs card-header-tabs" id="patientsTabs" role="tablist">
              <li class="nav-item" role="presentation">
                <button class="nav-link active" id="tabPatientsBtn" data-bs-toggle="tab" data-bs-target="#tabPatients" type="button" role="tab" aria-controls="tabPatients" aria-selected="true">Pacientes</button>
              </li>
              <li class="nav-item" role="presentation">
                <button class="nav-link" id="tabAnalisisBtn" data-bs-toggle="tab" data-bs-target="#tabAnalisis" type="button" role="tab" aria-controls="tabAnalisis" aria-selected="false">Análisis</button>
              </li>
              <li class="nav-item" role="presentation">
                <button class="nav-link" id="tabHistoriaBtn" data-bs-toggle="tab" data-bs-target="#tabHistoria" type="button" role="tab" aria-controls="tabHistoria" aria-selected="false">Historial clínico</button>
              </li>
            </ul>
            <div class="d-flex gap-2">
              <button id="btnAddPatient" class="btn btn-primary btn-sm">Nuevo</button>
              <button id="btnNewAnalisis" class="btn btn-primary btn-sm d-none" type="button">Nuevo análisis</button>
              <button id="btnNewHistoria" class="btn btn-primary btn-sm d-none" type="button">Nuevo registro</button>
            </div>
          </div>
          <div class="card-body">
            <div class="tab-content" id="patientsTabsContent">
              <div class="tab-pane fade show active" id="tabPatients" role="tabpanel" aria-labelledby="tabPatientsBtn" tabindex="0">
                <div class="table-responsive">
                  <table class="table table-sm align-middle table-nowrap">
                    <thead>
                      <tr>
                        <th>Nombre</th>
                        <th>DNI</th>
                        <th>Teléfono</th>
                        <th class="text-end">Acciones</th>
                      </tr>
                    </thead>
                    <tbody id="patientsBody"></tbody>
                  </table>
                </div>
              </div>

              <div class="tab-pane fade" id="tabAnalisis" role="tabpanel" aria-labelledby="tabAnalisisBtn" tabindex="0">
                <div class="row g-2 align-items-end">
                  <div class="col-12 col-md-6">
                    <label class="form-label">Paciente</label>
                    <select id="selectAnalisisPatient" class="form-select"></select>
                  </div>
                </div>
                <div id="analisisList" class="vstack gap-2 mt-3"></div>
              </div>

              <div class="tab-pane fade" id="tabHistoria" role="tabpanel" aria-labelledby="tabHistoriaBtn" tabindex="0">
                <div class="row g-2 align-items-end">
                  <div class="col-12 col-md-6">
                    <label class="form-label">Paciente</label>
                    <select id="selectHistoryPatient" class="form-select"></select>
                  </div>
                </div>
                <div class="border rounded p-3 mt-3">
                  <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between">
                    <div class="fw-semibold">Resumen</div>
                    <div class="d-flex gap-2">
                      <button id="btnPdfHistory" class="btn btn-outline-dark btn-sm" type="button">PDF</button>
                      <button id="btnPrintHistory" class="btn btn-outline-secondary btn-sm" type="button">Imprimir</button>
                      <button id="btnGenerateReport" class="btn btn-outline-primary btn-sm" type="button">Generar informe</button>
                    </div>
                  </div>
                  <div id="historySummary" class="mt-2"></div>
                </div>
                <div id="historyTabList" class="vstack gap-2 mt-3"></div>
              </div>
            </div>
          </div>
        </div>

        <div id="panelAppointments" class="card shadow-sm d-none">
          <div class="card-header d-flex flex-wrap gap-2 align-items-center justify-content-between">
            <div class="fw-semibold">Turnos</div>
            <button id="btnAddAppointment" class="btn btn-primary btn-sm">Nuevo</button>
          </div>
          <div class="card-body">
            <div class="table-responsive">
              <table class="table table-sm align-middle table-nowrap">
                <thead>
                  <tr>
                    <th>Fecha</th>
                    <th>Paciente</th>
                    <th>Doctor</th>
                    <th>Estado</th>
                    <th class="text-end">Acciones</th>
                  </tr>
                </thead>
                <tbody id="appointmentsBody"></tbody>
              </table>
            </div>
          </div>
        </div>

        <div id="panelDoctors" class="card shadow-sm d-none">
          <div class="card-header d-flex flex-wrap gap-2 align-items-center justify-content-between">
            <div class="fw-semibold">Médicos</div>
            <button id="btnAddDoctor" class="btn btn-primary btn-sm">Nuevo</button>
          </div>
          <div class="card-body">
            <div class="table-responsive">
              <table class="table table-sm align-middle table-nowrap">
                <thead>
                  <tr>
                    <th>Nombre</th>
                    <th>Matrícula</th>
                    <th>Teléfono</th>
                    <th>DNI</th>
                    <th>Email</th>
                    <th>Especialidad</th>
                    <th class="text-end">Acciones</th>
                  </tr>
                </thead>
                <tbody id="doctorsBody"></tbody>
              </table>
            </div>
          </div>
        </div>

        <div id="panelPayments" class="card shadow-sm d-none">
          <div class="card-header d-flex flex-wrap gap-2 align-items-center justify-content-between">
            <div class="fw-semibold">Pagos</div>
            <div class="d-flex gap-2">
              <button id="btnPayNext" class="btn btn-primary btn-sm" type="button">Pagar próximo mes</button>
              <button id="btnSyncPaypal" class="btn btn-outline-secondary btn-sm" type="button">Sincronizar</button>
              <button id="btnRetryPayment" class="btn btn-warning btn-sm d-none" type="button">Reintentar pago</button>
              <button id="btnResetDb" class="btn btn-outline-danger btn-sm" type="button">Limpiar base</button>
            </div>
          </div>
          <div class="card-body">
            <div class="table-responsive">
              <table class="table table-sm align-middle">
                <thead>
                  <tr>
                    <th>Mes</th>
                    <th>Estado</th>
                    <th>Suscripción</th>
                    <th>Pagado</th>
                    <th>Evento</th>
                    <th class="text-end">ID</th>
                  </tr>
                </thead>
                <tbody id="paymentsBody"></tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="modal fade" id="modalPatient" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="modalPatientTitle">Paciente</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>
        <form id="formPatient">
          <div class="modal-body vstack gap-2">
            <input type="hidden" name="id">
            <div>
              <label class="form-label">Nombre</label>
              <input class="form-control" name="nombre" type="text" required>
            </div>
            <div>
              <label class="form-label">DNI</label>
              <input class="form-control" name="dni" type="text" required>
            </div>
            <div>
              <label class="form-label">Teléfono</label>
              <input class="form-control" name="telefono" type="text" required>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
            <button class="btn btn-primary" type="submit">Guardar</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <div class="modal fade" id="modalHistory" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="modalHistoryTitle">Historial clínico</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>
        <div class="modal-body vstack gap-3">
          <div>
            <div id="historyPatientMeta" class="small text-muted"></div>
            <div id="historyQuickBar" class="d-flex flex-wrap gap-2 mt-2">
              <button class="btn btn-outline-secondary btn-sm" type="button" data-history-type="interconsulta">Interconsulta</button>
              <button class="btn btn-outline-secondary btn-sm" type="button" data-history-type="medicamento">Medicamento</button>
              <button id="btnHistoryNewAppt" class="btn btn-outline-primary btn-sm ms-auto" type="button">Nuevo turno</button>
            </div>
          </div>

          <div id="historyList" class="vstack gap-2"></div>

          <form id="formHistoryEntry" class="border rounded p-3">
            <input type="hidden" name="patient_id">
            <input type="hidden" name="tipo" value="nota">
            <div class="row g-2">
              <div id="doctorSection" class="col-12 col-md-4">
                <label class="form-label">Médico</label>
                <select id="selectHistoryDoctor" class="form-select" name="doctor_id"></select>
              </div>
              <div class="col-12 col-md-3">
                <label class="form-label">Atendido</label>
                <select class="form-select" name="atendido">
                  <option value="0" selected>No</option>
                  <option value="1">Sí</option>
                </select>
              </div>
              <div class="col-12 col-md-5 d-flex align-items-end">
                <button class="btn btn-primary w-100" type="submit">Guardar</button>
              </div>

              <div id="diagnosisSection" class="col-12">
                <label class="form-label">Diagnóstico aparente</label>
                <input class="form-control" name="diagnostico" type="text">
              </div>

              <div id="treatmentSection" class="col-12">
                <div class="row g-2">
                  <div class="col-12 col-md-6">
                    <label class="form-label">Medicamento y horarios</label>
                    <textarea class="form-control d-none" name="medicamentos" rows="2"></textarea>
                    <div class="row g-2 mt-2">
                      <div class="col-12 col-md-5">
                        <input id="inputMedName" class="form-control form-control-sm" type="text" placeholder="Medicamento">
                      </div>
                      <div class="col-12 col-md-5">
                        <select id="selectMedFreq" class="form-select form-select-sm">
                          <option value="4">Cada 4 hs (08:00, 12:00, 16:00, 20:00)</option>
                          <option value="8" selected>Cada 8 hs (08:00, 16:00)</option>
                          <option value="12">Cada 12 hs (08:00, 20:00)</option>
                          <option value="24">Cada 24 hs (08:00)</option>
                        </select>
                      </div>
                      <div class="col-12 col-md-2 d-grid">
                        <button id="btnAddMedSchedule" class="btn btn-outline-secondary btn-sm" type="button">Agregar</button>
                      </div>
                      <div class="col-12">
                        <div id="medScheduleList" class="vstack gap-1"></div>
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              <div class="col-12">
                <label class="form-label">Descripción</label>
                <textarea class="form-control" name="descripcion" rows="3" placeholder="Indicaciones / cada cuánto / observaciones"></textarea>
              </div>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>

  <div class="modal fade" id="modalAnalisis" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="modalAnalisisTitle">Nuevo análisis</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>
        <div class="modal-body">
          <form id="formAnalisis" class="vstack gap-3">
            <div class="row g-2">
              <div class="col-12 col-md-6">
                <label class="form-label">Paciente</label>
                <select id="selectAnalisisPatientModal" class="form-select" name="patient_id" required></select>
              </div>
              <div class="col-12 col-md-6">
                <label class="form-label">Médico</label>
                <select id="selectAnalisisDoctor" class="form-select" name="doctor_id"></select>
              </div>
              <div class="col-12 col-md-4">
                <label class="form-label">Fecha</label>
                <input class="form-control" name="fecha" type="datetime-local">
              </div>
              <div class="col-12 col-md-8">
                <label class="form-label">Tipo de estudio</label>
                <select id="selectAnalisisCategoria" class="form-select" name="analisis_categoria" required>
                  <option value="sangre">Sangre</option>
                  <option value="orina">Orina</option>
                  <option value="sangre_orina">Sangre + Orina</option>
                  <option value="sangre_orina_fecal">Sangre + Orina + Fecal</option>
                  <option value="fecal">Fecal</option>
                  <option value="rayo">Rayo</option>
                  <option value="placa">Placa</option>
                  <option value="radio">Radio</option>
                  <option value="ecodopler">Ecodopler</option>
                  <option value="otro">Otro</option>
                </select>
              </div>
              <div class="col-12">
                <label class="form-label">Análisis / estudios a realizar</label>
                <div id="analysisOptions" class="d-flex flex-wrap gap-2"></div>
              </div>
              <div class="col-12">
                <label class="form-label">Observación</label>
                <textarea class="form-control" name="descripcion" rows="2"></textarea>
              </div>
            </div>
            <div class="d-flex gap-2 justify-content-end">
              <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
              <button class="btn btn-primary" type="submit">Guardar</button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>

  <div class="modal fade" id="modalAppointment" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Turno</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>
        <form id="formAppointment">
          <div class="modal-body vstack gap-2">
            <input type="hidden" name="id">
            <div>
              <label class="form-label">Paciente</label>
              <select class="form-select" name="patient_id" required></select>
            </div>
            <div>
              <label class="form-label">Especialidad</label>
              <select id="selectAppointmentSpecialty" class="form-select" required></select>
            </div>
            <div>
              <label class="form-label">Doctor</label>
              <select class="form-select" name="doctor_id" required></select>
            </div>
            <div>
              <label class="form-label">Fecha y hora</label>
              <input class="form-control" name="fecha" type="datetime-local" required>
            </div>
            <div>
              <label class="form-label">Estado</label>
              <select class="form-select" name="estado" required>
                <option value="pending">Pendiente</option>
                <option value="confirmed">Confirmado</option>
                <option value="cancelled">Cancelado</option>
                <option value="done">Realizado</option>
              </select>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
            <button class="btn btn-primary" type="submit">Guardar</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <div class="modal fade" id="modalHistoryReport" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="modalHistoryReportTitle">Informe</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>
        <div class="modal-body">
          <textarea id="historyReportText" class="form-control" rows="14" readonly></textarea>
        </div>
        <div class="modal-footer">
          <button id="btnCopyHistoryReport" type="button" class="btn btn-outline-secondary">Copiar</button>
          <button id="btnPrintHistoryReport" type="button" class="btn btn-primary">Imprimir</button>
        </div>
      </div>
    </div>
  </div>

  <div class="modal fade" id="modalDoctor" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="modalDoctorTitle">Médico</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>
        <form id="formDoctor">
          <div class="modal-body vstack gap-2">
            <input type="hidden" name="id">
            <div>
              <label class="form-label">Nombre</label>
              <input class="form-control" name="nombre" type="text" required>
            </div>
            <div>
              <label class="form-label">Matrícula</label>
              <input class="form-control" name="matricula" type="text" required>
            </div>
            <div>
              <label class="form-label">Teléfono</label>
              <input class="form-control" name="telefono" type="text" required>
            </div>
            <div>
              <label class="form-label">DNI</label>
              <input class="form-control" name="dni" type="text" required>
            </div>
            <div>
              <label class="form-label">Correo</label>
              <input class="form-control" name="email" type="email" required>
            </div>
            <div>
              <label class="form-label">Especialidad</label>
              <input class="form-control" name="especialidad" type="text" required>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
            <button class="btn btn-primary" type="submit">Guardar</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="assets/app.js"></script>
</body>
</html>
