const state = {
  token: localStorage.getItem("token") || null,
  planStatus: null,
  currentPayment: null,
  writeLocked: false,
  user: null,
  clinic: null,
  patients: [],
  appointments: [],
  doctors: [],
  payments: [],
};

const PAYPAL_PAYMENT_LINK = "https://www.paypal.com/ncp/payment/92TG6PVPLF32G";

let dashClockIntervalId = null;

function showAlert(message, type = "info") {
  const el = document.getElementById("alertBox");
  el.className = `alert alert-${type}`;
  el.textContent = message;
  el.classList.remove("d-none");
  window.setTimeout(() => el.classList.add("d-none"), 5000);
}

async function apiFetch(path, { method = "GET", body = null, auth = true } = {}) {
  const headers = {};
  if (auth && state.token) {
    headers["Authorization"] = `Bearer ${state.token}`;
    headers["X-Auth-Token"] = state.token;
  }
  if (body && !(body instanceof FormData)) {
    headers["Content-Type"] = "application/json";
  }
  const url = new URL(path, window.location.href);
  const res = await fetch(url, {
    method,
    headers,
    body: body ? (body instanceof FormData ? body : JSON.stringify(body)) : null,
  });
  const text = await res.text();
  let data = null;
  try {
    data = text ? JSON.parse(text) : null;
  } catch {
    data = null;
  }
  if (res.ok && data === null) {
    const contentType = res.headers.get("content-type") || "";
    if (text === "") {
      throw new Error("Respuesta vacía del servidor");
    }
    if (!contentType.includes("application/json")) {
      throw new Error(`Respuesta no JSON del servidor: ${text.slice(0, 160)}`);
    }
    throw new Error(`JSON inválido del servidor: ${text.slice(0, 160)}`);
  }
  if (!res.ok) {
    if (auth && res.status === 401) {
      setLoggedOut();
      throw new Error("Sesión vencida. Iniciá sesión de nuevo.");
    }
    const isLocalHost = window.location.hostname === "localhost" || window.location.hostname === "127.0.0.1";
    const msg = data?.detail && isLocalHost ? `${data?.error || `Error ${res.status}`}: ${data.detail}` : data?.error || `Error ${res.status}`;
    const err = new Error(msg);
    err.status = res.status;
    err.data = data;
    throw err;
  }
  return data;
}

function setLoggedOut() {
  state.token = null;
  state.planStatus = null;
  state.user = null;
  state.clinic = null;
  localStorage.removeItem("token");
  document.cookie = "token=; Max-Age=0; path=/; SameSite=Lax";
  document.getElementById("viewAuth").classList.remove("d-none");
  document.getElementById("viewApp").classList.add("d-none");
  document.getElementById("btnLogout").classList.add("d-none");
  document.getElementById("navUser").classList.add("d-none");
  if (dashClockIntervalId) {
    window.clearInterval(dashClockIntervalId);
    dashClockIntervalId = null;
  }
}

function setLoggedIn() {
  document.getElementById("viewAuth").classList.add("d-none");
  document.getElementById("viewApp").classList.remove("d-none");
  document.getElementById("btnLogout").classList.remove("d-none");
  document.getElementById("navUser").classList.remove("d-none");

  document.getElementById("navUser").textContent = state.user ? `${state.user.nombre} (${state.user.role})` : "";
  let planText = state.planStatus ? `Plan: ${state.planStatus}` : "";
  if (state.planStatus === "active" && state.currentPayment && !state.currentPayment.paid) {
    planText = `${planText} (Mes impago)`;
  }
  document.getElementById("planStatus").textContent = planText;
  document.getElementById("clinicName").textContent = state.clinic ? `Clínica: ${state.clinic.nombre}` : "";

  const btn = document.getElementById("btnActivatePlan");
  const canActivate = state.planStatus && state.planStatus !== "active";
  btn.classList.toggle("d-none", !canActivate);
}

function setSidebarActive(view) {
  document.querySelectorAll("[data-view]").forEach((btn) => {
    btn.classList.toggle("active", btn.dataset.view === view);
  });
  document.getElementById("panelDashboard").classList.toggle("d-none", view !== "dashboard");
  document.getElementById("panelPatients").classList.toggle("d-none", view !== "patients");
  document.getElementById("panelAppointments").classList.toggle("d-none", view !== "appointments");
  document.getElementById("panelDoctors").classList.toggle("d-none", view !== "doctors");
  document.getElementById("panelPayments").classList.toggle("d-none", view !== "payments");
}

function renderPatients() {
  const body = document.getElementById("patientsBody");
  body.innerHTML = "";
  const lock = state.writeLocked;
  for (const p of state.patients) {
    const tr = document.createElement("tr");
    tr.innerHTML = `
      <td data-label="Nombre">${escapeHtml(p.nombre)}</td>
      <td data-label="DNI">${escapeHtml(p.dni)}</td>
      <td data-label="Teléfono">${escapeHtml(p.telefono)}</td>
      <td data-label="Acciones" class="text-end">
        <div class="d-inline-flex gap-2 justify-content-end flex-wrap">
          <button class="btn btn-success btn-sm rounded-circle p-0 d-inline-flex align-items-center justify-content-center" data-action="whatsapp" data-id="${p.id}" title="WhatsApp" style="width:36px;height:36px">
            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
              <path d="M13.601 2.326A7.913 7.913 0 0 0 8.005 0C3.59 0 .007 3.582.007 7.996c0 1.409.367 2.78 1.064 3.992L0 16l4.183-1.096a7.97 7.97 0 0 0 3.822.972h.003c4.413 0 7.996-3.582 7.996-7.996a7.94 7.94 0 0 0-2.403-5.554ZM8.008 14.53h-.003a6.62 6.62 0 0 1-3.372-.925l-.242-.144-2.48.65.66-2.414-.157-.248a6.58 6.58 0 0 1-1.006-3.47c0-3.634 2.957-6.59 6.596-6.59a6.56 6.56 0 0 1 4.66 1.93 6.55 6.55 0 0 1 1.93 4.66c0 3.634-2.957 6.59-6.586 6.59Zm3.617-4.945c-.198-.1-1.17-.578-1.352-.645-.182-.066-.314-.099-.446.099-.132.198-.512.645-.628.777-.116.132-.231.149-.43.05-.198-.1-.837-.308-1.594-.983-.589-.525-.987-1.176-1.103-1.374-.116-.198-.012-.305.088-.405.09-.09.198-.231.297-.347.1-.116.132-.198.198-.33.066-.132.033-.248-.017-.347-.05-.1-.446-1.074-.612-1.472-.162-.389-.327-.336-.446-.342l-.38-.007a.73.73 0 0 0-.528.248c-.182.198-.694.678-.694 1.653 0 .975.711 1.918.81 2.05.099.132 1.4 2.136 3.39 2.994.474.205.845.327 1.134.419.476.152.91.131 1.253.08.382-.057 1.17-.479 1.336-.942.165-.463.165-.86.116-.942-.05-.083-.182-.132-.38-.231Z"/>
            </svg>
          </button>
          <button class="btn btn-outline-success btn-sm" data-action="new-appt" data-id="${p.id}" ${lock ? "disabled" : ""}>Turno</button>
          <button class="btn btn-outline-primary btn-sm" data-action="edit" data-id="${p.id}" ${lock ? "disabled" : ""}>Editar</button>
          <button class="btn btn-outline-danger btn-sm" data-action="delete" data-id="${p.id}" ${lock ? "disabled" : ""}>Borrar</button>
        </div>
      </td>
    `;
    body.appendChild(tr);
  }
}

function renderAppointments() {
  const body = document.getElementById("appointmentsBody");
  body.innerHTML = "";
  const lock = state.writeLocked;
  for (const a of state.appointments) {
    const tr = document.createElement("tr");
    tr.innerHTML = `
      <td data-label="Fecha">${escapeHtml(formatDateTime(a.fecha))}</td>
      <td data-label="Paciente">${escapeHtml(a.patient_nombre)}</td>
      <td data-label="Doctor">${escapeHtml(a.doctor_nombre)}</td>
      <td data-label="Estado">${escapeHtml(a.estado)}</td>
      <td data-label="Acciones" class="text-end">
        <button class="btn btn-outline-primary btn-sm" data-action="edit-appt" data-id="${a.id}" ${lock ? "disabled" : ""}>Editar</button>
        <button class="btn btn-outline-danger btn-sm" data-action="delete-appt" data-id="${a.id}" ${lock ? "disabled" : ""}>Borrar</button>
      </td>
    `;
    body.appendChild(tr);
  }
}

function renderDoctors() {
  const body = document.getElementById("doctorsBody");
  body.innerHTML = "";
  if (!state.doctors.length) {
    const tr = document.createElement("tr");
    tr.innerHTML = `
      <td colspan="7" class="text-muted">Sin médicos registrados</td>
    `;
    body.appendChild(tr);
    return;
  }
  const lock = state.writeLocked;
  for (const d of state.doctors) {
    const tr = document.createElement("tr");
    tr.innerHTML = `
      <td data-label="Nombre">${escapeHtml(d.nombre || "")}</td>
      <td data-label="Matrícula">${escapeHtml(d.matricula || "")}</td>
      <td data-label="Teléfono">${escapeHtml(d.telefono || "")}</td>
      <td data-label="DNI">${escapeHtml(d.dni || "")}</td>
      <td data-label="Email">${escapeHtml(d.email || "")}</td>
      <td data-label="Especialidad">${escapeHtml(d.especialidad || "")}</td>
      <td data-label="Acciones" class="text-end">
        <button class="btn btn-outline-primary btn-sm" data-action="edit-doctor" data-id="${d.id}" ${lock ? "disabled" : ""}>Editar</button>
        <button class="btn btn-outline-danger btn-sm" data-action="delete-doctor" data-id="${d.id}" ${lock ? "disabled" : ""}>Borrar</button>
      </td>
    `;
    body.appendChild(tr);
  }
}

function renderPayments() {
  const body = document.getElementById("paymentsBody");
  body.innerHTML = "";
  if (!state.payments.length) {
    const tr = document.createElement("tr");
    tr.innerHTML = `
      <td colspan="6" class="text-muted">Sin pagos registrados</td>
    `;
    body.appendChild(tr);
    return;
  }
  for (const p of state.payments) {
    const ym = formatYearMonth(p.year, p.month);
    const tr = document.createElement("tr");
    tr.innerHTML = `
      <td data-label="Mes">${escapeHtml(ym)}</td>
      <td data-label="Estado">${escapeHtml(p.status || "")}</td>
      <td data-label="Suscripción">${escapeHtml(p.paypal_subscription_id || "")}</td>
      <td data-label="Pagado">${escapeHtml(formatDateTime(p.paid_at || ""))}</td>
      <td data-label="Referencia">
        <div class="fw-semibold">${escapeHtml(p.paypal_event_id || "")}</div>
        <div class="text-muted small">${escapeHtml(p.resource_id || "")}</div>
      </td>
      <td data-label="ID" class="text-end text-muted small">${escapeHtml(String(p.id || ""))}</td>
    `;
    body.appendChild(tr);
  }
}

function renderDashboard() {
  document.getElementById("dashClinic").textContent = state.clinic ? state.clinic.nombre : "";
  document.getElementById("dashPlan").textContent = state.planStatus ? state.planStatus : "";
  document.getElementById("dashPatientsCount").textContent = String(state.patients.length);
  document.getElementById("dashAppointmentsCount").textContent = String(state.appointments.length);
  document.getElementById("dashPaymentsCount").textContent = String(state.payments.length);
  const doctorsCount = state.doctors.length;
  const doctorsCountEl = document.getElementById("dashDoctorsCount");
  if (doctorsCountEl) doctorsCountEl.textContent = String(doctorsCount);
  const doctorsCountEl2 = document.getElementById("dashDoctorsCount2");
  if (doctorsCountEl2) doctorsCountEl2.textContent = `${doctorsCount} total`;

  const clockTimeEl = document.getElementById("dashClockTime");
  const clockDateEl = document.getElementById("dashClockDate");
  const updateClock = () => {
    if (!clockTimeEl) return;
    const now = new Date();
    clockTimeEl.textContent = now.toLocaleTimeString("es-AR", { hour: "2-digit", minute: "2-digit", second: "2-digit" });
    if (clockDateEl) {
      clockDateEl.textContent = now.toLocaleDateString("es-AR", { weekday: "long", year: "numeric", month: "long", day: "2-digit" });
    }
  };
  updateClock();
  if (clockTimeEl && !dashClockIntervalId) {
    dashClockIntervalId = window.setInterval(updateClock, 1000);
  }

  const apptDaysEl = document.getElementById("dashApptDays");
  if (apptDaysEl) {
    if (state.planStatus !== "active") {
      apptDaysEl.innerHTML = `<div class="text-muted small">Activá el plan para ver los turnos.</div>`;
    } else {
      const now = new Date();
      const start = new Date(now.getFullYear(), now.getMonth(), now.getDate());
      const dayKey = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;
      const map = new Map();
      for (const a of state.appointments) {
        const d = new Date(String(a.fecha || "").replace(" ", "T"));
        if (Number.isNaN(d.getTime())) continue;
        if (d < start) continue;
        const k = dayKey(d);
        const prev = map.get(k) || { total: 0, pending: 0, confirmed: 0, done: 0, cancelled: 0 };
        prev.total += 1;
        const st = String(a.estado || "").toLowerCase();
        if (st === "pending") prev.pending += 1;
        else if (st === "confirmed") prev.confirmed += 1;
        else if (st === "done") prev.done += 1;
        else if (st === "cancelled") prev.cancelled += 1;
        map.set(k, prev);
      }
      const rows = [];
      for (let i = 0; i < 7; i++) {
        const d = new Date(start);
        d.setDate(start.getDate() + i);
        const k = dayKey(d);
        const c = map.get(k) || { total: 0, pending: 0, confirmed: 0, done: 0, cancelled: 0 };
        const label = d.toLocaleDateString("es-AR", { weekday: "short", day: "2-digit", month: "2-digit" });
        rows.push(`
          <tr>
            <td>${escapeHtml(label)}</td>
            <td class="text-end">${escapeHtml(String(c.total))}</td>
            <td class="text-end text-muted small">${escapeHtml(String(c.pending))}</td>
          </tr>
        `);
      }
      apptDaysEl.innerHTML = `
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead>
              <tr>
                <th>Día</th>
                <th class="text-end">Total</th>
                <th class="text-end text-muted small">Pend.</th>
              </tr>
            </thead>
            <tbody>${rows.join("")}</tbody>
          </table>
        </div>
      `;
    }
  }

  const doctorsListEl = document.getElementById("dashDoctorsList");
  if (doctorsListEl) {
    if (state.planStatus !== "active") {
      doctorsListEl.innerHTML = `<div class="text-muted small">Activá el plan para ver los médicos.</div>`;
    } else if (!state.doctors.length) {
      doctorsListEl.innerHTML = `<div class="text-muted small">Sin médicos registrados</div>`;
    } else {
      const items = state.doctors.slice(0, 8).map((d) => {
        return `<div class="d-flex justify-content-between gap-2"><div class="fw-semibold">${escapeHtml(d.nombre || "")}</div><div class="text-muted small text-nowrap">${escapeHtml(d.especialidad || "")}</div></div>`;
      });
      doctorsListEl.innerHTML = items.join("");
    }
  }

  const hint = document.getElementById("dashHint");
  if (state.planStatus !== "active") {
    hint.textContent = "Tu plan está inactivo. Activá la suscripción para usar pacientes y turnos.";
  } else {
    hint.textContent = "Listo. Podés gestionar pacientes, turnos y ver los pagos.";
  }

  const canActivate = state.planStatus && state.planStatus !== "active";
  document.getElementById("btnActivatePlanDash").classList.toggle("d-none", !canActivate);
}

function escapeHtml(s) {
  return String(s ?? "")
    .replaceAll("&", "&amp;")
    .replaceAll("<", "&lt;")
    .replaceAll(">", "&gt;")
    .replaceAll('"', "&quot;")
    .replaceAll("'", "&#039;");
}

function formatDateTime(dt) {
  if (!dt) return "";
  const d = new Date(dt.replace(" ", "T"));
  if (Number.isNaN(d.getTime())) return dt;
  return d.toLocaleString();
}

function formatYearMonth(year, month) {
  const y = Number(year);
  const m = Number(month);
  if (!y || !m) return "";
  const d = new Date(Date.UTC(y, m - 1, 1));
  if (Number.isNaN(d.getTime())) return `${y}-${String(m).padStart(2, "0")}`;
  const label = d.toLocaleString(undefined, { month: "long", year: "numeric" });
  return label.charAt(0).toUpperCase() + label.slice(1);
}

function normalizePhone(phone) {
  return String(phone ?? "").replaceAll(/[^\d]/g, "").replace(/^0+/, "");
}

function nextAppointmentForPatient(patientId) {
  const now = new Date();
  const candidates = [];
  for (const a of state.appointments) {
    if (Number(a.patient_id) !== Number(patientId)) continue;
    const d = new Date(String(a.fecha || "").replace(" ", "T"));
    if (Number.isNaN(d.getTime())) continue;
    if (d < now) continue;
    candidates.push({ ...a, _date: d });
  }
  candidates.sort((a, b) => a._date - b._date);
  return candidates[0] || null;
}

function historyTypeLabel(tipo) {
  const t = String(tipo || "").toLowerCase();
  if (t === "interconsulta") return "Interconsulta";
  if (t === "analisis") return "Análisis";
  if (t === "medicamento") return "Medicamento";
  return "Nota";
}

function toDateTimeLocalValue(d) {
  const pad = (n) => String(n).padStart(2, "0");
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

function renderHistoryItems(container, items) {
  container.innerHTML = "";
  if (!items.length) {
    const el = document.createElement("div");
    el.className = "text-muted small";
    el.textContent = "Sin registros";
    container.appendChild(el);
    return;
  }

  for (const it of items) {
    const box = document.createElement("div");
    box.className = "border rounded p-2";
    const header = document.createElement("div");
    header.className = "d-flex flex-wrap gap-2 justify-content-between";
    const left = document.createElement("div");
    left.className = "fw-semibold";
    const atendidoTxt = Number(it.atendido || 0) === 1 ? "Atendido: Sí" : "Atendido: No";
    left.textContent = `${historyTypeLabel(it.tipo)} · ${formatDateTime(it.fecha)} · ${atendidoTxt}`;
    const right = document.createElement("div");
    right.className = "text-muted small";
    right.textContent = it.created_by_nombre ? String(it.created_by_nombre) : "";
    header.appendChild(left);
    header.appendChild(right);

    const body = document.createElement("div");
    body.className = "mt-1";
    body.innerHTML = escapeHtml(it.descripcion || "").replaceAll("\n", "<br>");

    box.appendChild(header);
    box.appendChild(body);
    container.appendChild(box);
  }
}

function nextPayableMonthFromState() {
  const now = new Date();
  const y = now.getFullYear();
  const m = now.getMonth() + 1;

  const unpaid = [];
  for (const p of state.payments || []) {
    const yy = Number(p.year);
    const mm = Number(p.month);
    if (!yy || !mm) continue;
    if (String(p.status || "").toLowerCase() === "paid") continue;
    unpaid.push({ year: yy, month: mm });
  }

  const future = unpaid
    .filter((p) => p.year > y || (p.year === y && p.month >= m))
    .sort((a, b) => (a.year - b.year) || (a.month - b.month));
  if (future.length) return future[0];

  unpaid.sort((a, b) => (a.year - b.year) || (a.month - b.month));
  return unpaid[0] || null;
}

function updatePayNextButton() {
  const btn = document.getElementById("btnPayNext");
  if (!btn) return;
  const next = nextPayableMonthFromState();
  if (!next) {
    btn.textContent = "Pagar próximo mes";
    return;
  }
  btn.textContent = `Pagar ${formatYearMonth(next.year, next.month)}`;
}

function currentPaymentFromState() {
  const now = new Date();
  const year = now.getFullYear();
  const month = now.getMonth() + 1;
  const row = (state.payments || []).find((p) => Number(p.year) === year && Number(p.month) === month) || null;
  const status = row ? String(row.status || "").toLowerCase() : null;
  return { year, month, status, paid: status === "paid" };
}

function updateWriteLockUi() {
  const btnAddPatient = document.getElementById("btnAddPatient");
  const btnAddAppointment = document.getElementById("btnAddAppointment");
  const btnAddDoctor = document.getElementById("btnAddDoctor");
  const lock = state.writeLocked;
  if (btnAddPatient) btnAddPatient.disabled = lock;
  if (btnAddAppointment) btnAddAppointment.disabled = lock;
  if (btnAddDoctor) btnAddDoctor.disabled = lock;
}

function ensureActivePlan() {
  if (state.planStatus !== "active") {
    showAlert("Tu plan está inactivo. Pagá para usar el sistema.", "warning");
    return false;
  }
  return true;
}

function ensureWriteAccess() {
  if (!ensureActivePlan()) return false;
  if (state.writeLocked) {
    const ym = state.currentPayment ? formatYearMonth(state.currentPayment.year, state.currentPayment.month) : "";
    showAlert(ym ? `Mes impago (${ym}). Podés ver, pero no crear/editar/borrar.` : "Mes impago. Podés ver, pero no crear/editar/borrar.", "warning");
    setSidebarActive("payments");
    return false;
  }
  return true;
}

async function refreshAll() {
  try {
    const me = await apiFetch("ajax/me.php");
    state.user = me.user;
    state.clinic = me.clinic;
    state.planStatus = me.plan_status;
    setLoggedIn();
  } catch {
    setLoggedOut();
    return;
  }

  try {
    const payments = await apiFetch("ajax/paypal/events.php?limit=100");
    state.payments = payments.items || [];
  } catch {
    state.payments = [];
  }
  state.currentPayment = currentPaymentFromState();
  state.writeLocked = state.planStatus === "active" && !state.currentPayment.paid;
  updateWriteLockUi();
  setLoggedIn();
  renderPayments();
  updatePayNextButton();
  document.getElementById("btnRetryPayment").classList.toggle("d-none", state.planStatus === "active");

  if (!ensureActivePlan()) {
    state.patients = [];
    state.appointments = [];
    state.doctors = [];
    renderPatients();
    renderAppointments();
    renderDoctors();
    renderDashboard();
    return;
  }

  const [patients, appointments, doctors] = await Promise.all([
    apiFetch("ajax/patients.php"),
    apiFetch("ajax/appointments.php"),
    apiFetch("ajax/doctors.php"),
  ]);

  state.patients = patients.items || [];
  state.appointments = appointments.items || [];
  state.doctors = doctors.items || [];
  renderPatients();
  renderAppointments();
  renderDoctors();
  renderDashboard();
  syncPatientTabs();
}

function fillSelect(el, items, { valueKey = "id", labelKey = "nombre", placeholder = "Seleccionar..." } = {}) {
  el.innerHTML = "";
  const opt = document.createElement("option");
  opt.value = "";
  opt.textContent = placeholder;
  el.appendChild(opt);
  for (const item of items) {
    const o = document.createElement("option");
    o.value = item[valueKey];
    o.textContent = item[labelKey];
    el.appendChild(o);
  }
}

async function boot() {
  wireUi();

  const params = new URLSearchParams(window.location.search);
  const paypal = params.get("paypal");
  if (paypal === "success") {
    showAlert("Pago aprobado. Actualizando estado del plan...", "success");
    if (state.token) {
      try {
        await apiFetch("ajax/me.php?sync_paypal=1");
        await refreshAll();
      } catch {
      }
    }
    params.delete("paypal");
    const q = params.toString();
    const newUrl = window.location.pathname + (q ? `?${q}` : "");
    window.history.replaceState({}, "", newUrl);
  } else if (paypal === "cancel") {
    showAlert("Pago cancelado.", "warning");
    params.delete("paypal");
    const q = params.toString();
    const newUrl = window.location.pathname + (q ? `?${q}` : "");
    window.history.replaceState({}, "", newUrl);
  } else if (paypal === "advance_success") {
    const token = params.get("token");
    try {
      if (token) {
        const r = await apiFetch("ajax/paypal/advance_payment.php", { method: "POST", body: { action: "capture", order_id: token } });
        const ym = r?.year && r?.month ? formatYearMonth(r.year, r.month) : "";
        showAlert(ym ? `Pago registrado para ${ym}.` : "Pago registrado.", "success");
        if (state.token) {
          await refreshAll();
        }
      } else {
        showAlert("Pago aprobado. Sin token para capturar.", "warning");
      }
    } catch (err) {
      showAlert(err.message, "danger");
    }
    params.delete("paypal");
    params.delete("token");
    params.delete("PayerID");
    const q = params.toString();
    const newUrl = window.location.pathname + (q ? `?${q}` : "");
    window.history.replaceState({}, "", newUrl);
  } else if (paypal === "advance_cancel") {
    showAlert("Pago cancelado.", "warning");
    params.delete("paypal");
    params.delete("token");
    params.delete("PayerID");
    const q = params.toString();
    const newUrl = window.location.pathname + (q ? `?${q}` : "");
    window.history.replaceState({}, "", newUrl);
  }

  if (!state.token) return;

  try {
    let me = await apiFetch("ajax/me.php");
    if (me.plan_status !== "active") {
      try {
        me = await apiFetch("ajax/me.php?sync_paypal=1");
      } catch {
      }
    }
    state.user = me.user;
    state.clinic = me.clinic;
    state.planStatus = me.plan_status;
    await refreshAll();
    setLoggedIn();
    setSidebarActive("dashboard");
  } catch {
    setLoggedOut();
  }
}

function syncPatientTabs() {
  const selAnalisis = document.getElementById("selectAnalisisPatient");
  const selHistory = document.getElementById("selectHistoryPatient");
  if (!selAnalisis || !selHistory) return;
  const selDoctor = document.getElementById("selectHistoryDoctor");
  const selAnalisisPatientModal = document.getElementById("selectAnalisisPatientModal");
  const selAnalisisDoctor = document.getElementById("selectAnalisisDoctor");

  const prevA = selAnalisis.value;
  const prevH = selHistory.value;
  fillSelect(selAnalisis, state.patients, { labelKey: "nombre", placeholder: "Seleccionar paciente..." });
  fillSelect(selHistory, state.patients, { labelKey: "nombre", placeholder: "Seleccionar paciente..." });
  if (selAnalisisPatientModal) {
    const prevAM = selAnalisisPatientModal.value;
    fillSelect(selAnalisisPatientModal, state.patients, { labelKey: "nombre", placeholder: "Seleccionar paciente..." });
    if (prevAM) selAnalisisPatientModal.value = prevAM;
  }
  if (selDoctor) {
    const prevD = selDoctor.value;
    fillSelect(selDoctor, state.doctors, { labelKey: "nombre", placeholder: "Sin médico..." });
    if (prevD) selDoctor.value = prevD;
  }
  if (selAnalisisDoctor) {
    const prevAD = selAnalisisDoctor.value;
    fillSelect(selAnalisisDoctor, state.doctors, { labelKey: "nombre", placeholder: "Sin médico..." });
    if (prevAD) selAnalisisDoctor.value = prevAD;
  }

  if (prevA) selAnalisis.value = prevA;
  if (prevH) selHistory.value = prevH;

  if (!selAnalisis.value && state.patients.length) selAnalisis.value = String(state.patients[0].id);
  if (!selHistory.value && state.patients.length) selHistory.value = String(state.patients[0].id);
}

function wireUi() {
  document.querySelectorAll("[data-toggle-password]").forEach((btn) => {
    btn.addEventListener("click", () => {
      const targetId = btn.getAttribute("data-toggle-password");
      if (!targetId) return;
      const input = document.getElementById(targetId);
      if (!input) return;
      const show = input.type === "password";
      input.type = show ? "text" : "password";
      btn.textContent = show ? "Ocultar" : "Ver";
    });
  });

  document.getElementById("btnLogout").addEventListener("click", () => {
    setLoggedOut();
    showAlert("Sesión cerrada", "secondary");
  });

  document.getElementById("btnActivatePlan").addEventListener("click", async () => {
    setSidebarActive("payments");
    showAlert("Te llevo a PayPal para pagar.", "info");
    window.open(PAYPAL_PAYMENT_LINK, "_blank");
  });

  document.getElementById("btnActivatePlanDash").addEventListener("click", async () => {
    setSidebarActive("payments");
    showAlert("Te llevo a PayPal para pagar.", "info");
    window.open(PAYPAL_PAYMENT_LINK, "_blank");
  });

  document.getElementById("btnSyncPaypal").addEventListener("click", async () => {
    try {
      await apiFetch("ajax/me.php?sync_paypal=1");
      await refreshAll();
      showAlert("Estado actualizado.", "success");
    } catch (err) {
      showAlert(err.message, "danger");
    }
  });

  document.getElementById("btnPayNext").addEventListener("click", async () => {
    const next = nextPayableMonthFromState();
    const ym = next ? formatYearMonth(next.year, next.month) : "";
    showAlert(ym ? `Pago de ${ym}: abrí PayPal.` : "Abrí PayPal.", "info");
    window.open(PAYPAL_PAYMENT_LINK, "_blank");
  });

  const btnResetDb = document.getElementById("btnResetDb");
  if (btnResetDb) {
    btnResetDb.addEventListener("click", async () => {
      if (!state.user || state.user.role !== "admin") {
        showAlert("Solo admin puede limpiar la base.", "warning");
        return;
      }
      try {
        showAlert("Limpiando base...", "info");
        await apiFetch("ajax/me.php", { method: "POST", body: { action: "reset_db", confirm: "BORRAR" } });
        showAlert("Base limpiada.", "success");
        await refreshAll();
      } catch (err) {
        showAlert(err.message, "danger");
      }
    });
  }

  document.getElementById("btnRetryPayment").addEventListener("click", async () => {
    setSidebarActive("payments");
    showAlert("Abrí PayPal.", "info");
    window.open(PAYPAL_PAYMENT_LINK, "_blank");
  });

  document.getElementById("formLogin").addEventListener("submit", async (e) => {
    e.preventDefault();
    const form = e.currentTarget;
    const data = Object.fromEntries(new FormData(form).entries());
    try {
      const res = await apiFetch("ajax/login.php", { method: "POST", body: data, auth: false });
      if (!res?.token) {
        throw new Error("Login inválido: el servidor no devolvió token");
      }
      state.token = res.token;
      state.planStatus = res.plan_status;
      state.user = res.user;
      state.clinic = res.clinic;
      localStorage.setItem("token", state.token);
      setLoggedIn();
      await refreshAll();
      setSidebarActive("dashboard");
      showAlert("Bienvenido", "success");
      form.reset();
    } catch (err) {
      showAlert(err.message, "danger");
    }
  });

  document.getElementById("formRegister").addEventListener("submit", async (e) => {
    e.preventDefault();
    const form = e.currentTarget;
    const data = Object.fromEntries(new FormData(form).entries());
    try {
      await apiFetch("ajax/register_clinic.php", { method: "POST", body: data, auth: false });
      showAlert("Clínica creada. Ahora podés iniciar sesión.", "success");
      document.getElementById("tabLogin").click();
      form.reset();
    } catch (err) {
      showAlert(err.message, "danger");
    }
  });

  document.querySelectorAll("[data-view]").forEach((btn) => {
    btn.addEventListener("click", () => setSidebarActive(btn.dataset.view));
  });

  const modalPatient = new bootstrap.Modal("#modalPatient");
  const formPatient = document.getElementById("formPatient");
  const modalHistory = new bootstrap.Modal("#modalHistory");
  const formHistory = document.getElementById("formHistoryEntry");
  const modalAnalisis = document.getElementById("modalAnalisis") ? new bootstrap.Modal("#modalAnalisis") : null;
  const formAnalisis = document.getElementById("formAnalisis");
  const selAnalisisPatientModal = document.getElementById("selectAnalisisPatientModal");
  const selAnalisisDoctor = document.getElementById("selectAnalisisDoctor");
  const selAnalisisCategoria = document.getElementById("selectAnalisisCategoria");
  const historyList = document.getElementById("historyList");
  const historyMeta = document.getElementById("historyPatientMeta");
  const historyTitle = document.getElementById("modalHistoryTitle");
  const btnHistoryNewAppt = document.getElementById("btnHistoryNewAppt");
  const historyQuickBar = document.getElementById("historyQuickBar");
  const analysisOptions = document.getElementById("analysisOptions");
  const treatmentSection = document.getElementById("treatmentSection");
  const diagnosisSection = document.getElementById("diagnosisSection");
  const doctorSection = document.getElementById("doctorSection");
  const inputMedName = document.getElementById("inputMedName");
  const selectMedFreq = document.getElementById("selectMedFreq");
  const btnAddMedSchedule = document.getElementById("btnAddMedSchedule");
  const medScheduleList = document.getElementById("medScheduleList");
  const analisisList = document.getElementById("analisisList");
  const historyTabList = document.getElementById("historyTabList");
  const historySummary = document.getElementById("historySummary");
  const selAnalisis = document.getElementById("selectAnalisisPatient");
  const selHistory = document.getElementById("selectHistoryPatient");
  const btnNewAnalisis = document.getElementById("btnNewAnalisis");
  const btnNewHistoria = document.getElementById("btnNewHistoria");
  const patientsTabs = document.getElementById("patientsTabs");
  const btnPdfHistory = document.getElementById("btnPdfHistory");
  const btnPrintHistory = document.getElementById("btnPrintHistory");
  const btnGenerateReport = document.getElementById("btnGenerateReport");
  const modalHistoryReport = document.getElementById("modalHistoryReport") ? new bootstrap.Modal("#modalHistoryReport") : null;
  const historyReportText = document.getElementById("historyReportText");
  const btnCopyHistoryReport = document.getElementById("btnCopyHistoryReport");
  const btnPrintHistoryReport = document.getElementById("btnPrintHistoryReport");
  const selectAppointmentSpecialty = document.getElementById("selectAppointmentSpecialty");

  const medScheduleState = { items: [] };
  const historyCache = new Map();
  const reportContext = { patient: null, summary: null };

  const fetchHistory = async (patientId) => {
    const res = await apiFetch(`ajax/patients.php?history=${encodeURIComponent(String(patientId))}`);
    return res.items || [];
  };

  const ANALISIS_OPCIONES = {
    sangre: ["Hemograma", "Glucemia", "Colesterol", "Triglicéridos", "Urea", "Creatinina", "TGO", "TGP"],
    orina: ["Orina completa", "Urocultivo", "Proteínas en orina"],
    fecal: ["Parasitológico", "Coprocultivo", "Sangre oculta en materia fecal"],
    sangre_orina: ["Hemograma", "Glucemia", "Colesterol", "Triglicéridos", "Urea", "Creatinina", "Orina completa", "Urocultivo"],
    sangre_orina_fecal: [
      "Hemograma",
      "Glucemia",
      "Colesterol",
      "Triglicéridos",
      "Urea",
      "Creatinina",
      "Orina completa",
      "Urocultivo",
      "Parasitológico",
      "Coprocultivo",
      "Sangre oculta en materia fecal",
    ],
    rayo: ["Rx tórax", "Rx columna", "Rx cráneo", "Rx pelvis"],
    placa: ["Placa dental", "Placa de tórax"],
    radio: ["Radiografía (detalle en descripción)"],
    ecodopler: ["Eco Doppler arterial", "Eco Doppler venoso", "Eco Doppler carotídeo", "Eco abdominal"],
    otro: ["Otro (detalle en descripción)"],
  };

  const renderAnalisisOpciones = (categoria) => {
    if (!analysisOptions) return;
    const opts = ANALISIS_OPCIONES[categoria] || [];
    analysisOptions.innerHTML = "";
    const baseId = `analisis_${String(categoria || "x").replace(/[^a-z0-9_-]/gi, "_")}_${Date.now()}`;
    for (let i = 0; i < opts.length; i++) {
      const opt = opts[i];
      const wrap = document.createElement("div");
      wrap.className = "form-check form-check-inline m-0";
      const input = document.createElement("input");
      input.className = "form-check-input";
      input.type = "checkbox";
      input.name = "analisis_items";
      input.value = opt;
      input.id = `${baseId}_${i}`;
      const label = document.createElement("label");
      label.className = "form-check-label";
      label.textContent = opt;
      label.htmlFor = input.id;
      wrap.appendChild(input);
      wrap.appendChild(label);
      analysisOptions.appendChild(wrap);
    }
  };

  const parseJsonArray = (value) => {
    if (!value) return [];
    if (Array.isArray(value)) return value.map((x) => String(x));
    try {
      const parsed = JSON.parse(String(value));
      if (!Array.isArray(parsed)) return [];
      return parsed.map((x) => String(x));
    } catch {
      return [];
    }
  };

  const tipoLabel = (t) => {
    const v = String(t || "").toLowerCase();
    if (v === "interconsulta") return "Interconsulta";
    if (v === "analisis") return "Análisis";
    if (v === "medicamento") return "Medicamento";
    if (v === "nota") return "Nota";
    return t || "";
  };

  const renderHistoryGrid = (container, items) => {
    if (!container) return;
    const rows = Array.isArray(items) ? items : [];
    if (!rows.length) {
      container.innerHTML = `<div class="text-muted small">Sin registros</div>`;
      return;
    }
    const table = document.createElement("table");
    table.className = "table table-sm align-middle small";
    table.innerHTML = `
      <thead>
        <tr>
          <th>ID</th>
          <th>Fecha</th>
          <th>Tipo</th>
          <th>Atendido</th>
          <th>Médico</th>
          <th>Diagnóstico</th>
          <th>Detalle</th>
          <th>Medicamento y horarios</th>
        </tr>
      </thead>
      <tbody></tbody>
    `;
    const tbody = table.querySelector("tbody");
    for (const it of rows) {
      const tr = document.createElement("tr");
      const itemsArr = parseJsonArray(it.estudios_json);
      const tipoTxt =
        String(it.tipo || "").toLowerCase() === "analisis" && it.analisis_categoria
          ? `${tipoLabel(it.tipo)} - ${it.analisis_categoria}`
          : tipoLabel(it.tipo);
      const detalle =
        String(it.tipo || "").toLowerCase() === "analisis"
          ? [it.analisis_categoria ? `(${it.analisis_categoria})` : "", itemsArr.join(", ")].filter(Boolean).join(" ")
          : String(it.descripcion || "");
      const meds = it.medicamentos ? String(it.medicamentos) : String(it.tipo || "").toLowerCase() === "medicamento" ? String(it.descripcion || "") : "";
      const doc = it.doctor_nombre || it.created_by_nombre || "";
      const dx = it.diagnostico ? String(it.diagnostico) : "";
      const atendido = Number(it.atendido || 0) === 1 ? "Sí" : "No";
      tr.innerHTML = `
        <td data-label="ID">${escapeHtml(String(it.id ?? ""))}</td>
        <td data-label="Fecha">${escapeHtml(formatDateTime(it.fecha))}</td>
        <td data-label="Tipo">${escapeHtml(tipoTxt)}</td>
        <td data-label="Atendido">${escapeHtml(atendido)}</td>
        <td data-label="Médico">${escapeHtml(doc)}</td>
        <td data-label="Diagnóstico">${escapeHtml(dx)}</td>
        <td data-label="Detalle">${escapeHtml(detalle)}</td>
        <td data-label="Medicamento y horarios">${escapeHtml(meds)}</td>
      `;
      tbody.appendChild(tr);
    }
    container.innerHTML = "";
    const wrap = document.createElement("div");
    wrap.className = "table-responsive";
    wrap.appendChild(table);
    container.appendChild(wrap);
  };

  const normalizeStr = (v) => String(v || "").trim();

  const buildHistorySummary = (patient, items) => {
    const rows = Array.isArray(items) ? items : [];
    const medicamentos = [];
    const latest = rows[0] || null;
    const diagnostico = latest ? normalizeStr(latest.diagnostico) : "";
    const doctor = latest ? normalizeStr(latest.doctor_nombre || latest.created_by_nombre) : "";
    const atendido = latest ? (Number(latest.atendido || 0) === 1 ? 1 : 0) : 0;
    const fecha = latest ? String(latest.fecha || "") : "";
    const descripcion = latest ? String(latest.descripcion || "") : "";
    const lastTipo = latest ? String(latest.tipo || "").toLowerCase() : "";
    const lastMeds = latest ? normalizeStr(latest.medicamentos) || (lastTipo === "medicamento" ? normalizeStr(latest.descripcion) : "") : "";

    for (const it of rows) {
      const tipo = String(it.tipo || "").toLowerCase();
      const meds = normalizeStr(it.medicamentos) || (tipo === "medicamento" ? normalizeStr(it.descripcion) : "");
      if (meds) medicamentos.push(meds);
    }

    const uniq = (arr) => Array.from(new Set(arr.map((x) => normalizeStr(x)).filter(Boolean)));
    return {
      patient,
      diagnostico,
      doctor,
      medicamentos: uniq(medicamentos),
      last: { atendido, fecha, descripcion, meds: lastMeds },
    };
  };

  const renderHistorySummary = (container, summary) => {
    if (!container) return;
    if (!summary || !summary.patient) {
      container.innerHTML = `<div class="text-muted small">Seleccioná un paciente</div>`;
      return;
    }
    const medsLines = summary.medicamentos.slice(0, 8).map((m) => `<li>${escapeHtml(m)}</li>`);

    container.innerHTML = `
      <div class="row g-2">
        <div class="col-12 col-md-6">
          <div class="text-muted small">Médico</div>
          <div class="fw-semibold">${escapeHtml(summary.doctor || "-")}</div>
        </div>
        <div class="col-12 col-md-6">
          <div class="text-muted small">Diagnóstico aparente</div>
          <div class="fw-semibold">${escapeHtml(summary.diagnostico || "-")}</div>
        </div>
        <div class="col-12 col-md-6">
          <div class="text-muted small">Medicamento y horarios</div>
          ${medsLines.length ? `<ul class="mb-0 ps-3">${medsLines.join("")}</ul>` : `<div class="small text-muted">-</div>`}
        </div>
      </div>
    `;
  };

  const buildReportText = (summary, items) => {
    const p = summary?.patient || {};
    const lines = [];
    lines.push(`INFORME CLÍNICO`);
    lines.push(`Paciente: ${p.nombre || ""}  DNI: ${p.dni || ""}  Tel: ${p.telefono || ""}`);
    lines.push(`Médico: ${summary.doctor || "-"}`);
    lines.push(`Diagnóstico aparente: ${summary.diagnostico || "-"}`);
    lines.push(``);
    lines.push(`Medicamento y horarios:`);
    lines.push(summary.medicamentos.length ? summary.medicamentos.map((m) => `- ${m}`).join("\n") : `- (sin registros)`);
    lines.push(``);
    const rows = (items || []).filter((x) => String(x.tipo || "").toLowerCase() !== "analisis");
    lines.push(`Historial (últimos ${Math.min(50, rows.length)}):`);
    for (const it of rows.slice(0, 50)) {
      const tipo = tipoLabel(it.tipo);
      const fecha = formatDateTime(it.fecha);
      const doc = it.doctor_nombre || it.created_by_nombre || "";
      const dx = it.diagnostico ? ` Dx: ${it.diagnostico}` : "";
      const detalle = String(it.descripcion || "");
      lines.push(`- [${fecha}] ${tipo}${doc ? ` (${doc})` : ""}: ${detalle}${dx}`);
    }
    return lines.join("\n");
  };

  const buildPrintPage = (title, html) => `<!doctype html>
      <html>
        <head>
          <meta charset="utf-8">
          <title>${escapeHtml(title)}</title>
          <style>
            @page{margin:18mm;}
            body{font-family:Arial,Helvetica,sans-serif;font-size:11.5px;line-height:1.25;margin:24px;}
            h1{font-size:18px;margin:0 0 8px;}
            h2{font-size:14px;margin:16px 0 8px;}
            table{width:100%;border-collapse:collapse;margin-top:12px;}
            th,td{border:1px solid #ddd;padding:6px;vertical-align:top;}
            th{background:#f5f5f5;text-align:left;}
            .muted{color:#666;}
            .kv{width:100%;border-collapse:collapse;margin-top:8px;}
            .kv td{border:none;padding:3px 0;vertical-align:top;}
            .kv .k{width:140px;color:#666;padding-right:12px;}
            .badge{display:inline-block;border:1px solid #111;border-radius:10px;padding:1px 8px;font-size:11px;line-height:18px;}
            .badge-ok{background:#e8f6ee;}
            .badge-no{background:#fbeaea;}
            .pre{white-space:pre-wrap;word-break:break-word;}
            .boleta-header{display:flex;align-items:center;gap:12px;border-bottom:2px solid #000;padding-bottom:10px;margin-bottom:10px;}
            .boleta-logo{width:64px;height:64px;object-fit:contain;border:2px solid #fff;background:#fff;border-radius:12px;padding:2px;}
            .boleta-title{font-size:18px;font-weight:700;margin:0;}
            .boleta-meta{display:flex;gap:12px;flex-wrap:wrap;}
            .boleta-meta .item{font-size:12px;}
            .report-header{display:flex;flex-direction:column;align-items:center;gap:10px;margin-bottom:6px;}
            .report-logo{width:132px;height:132px;object-fit:contain;}
            .report-title{text-align:center;font-size:30px;font-weight:900;letter-spacing:0.08em;}
            .report-subtitle{text-align:center;color:#444;margin-bottom:16px;font-size:12px;}
            .report-box{border:2px solid #000;border-radius:10px;padding:12px;}
            .report-patient{display:grid;grid-template-columns:1fr 1fr;gap:6px 14px;}
            .report-body{border-top:1px solid #ddd;padding-top:10px;margin-top:10px;}
          </style>
        </head>
        <body>
          ${html}
        </body>
      </html>`;

  const printHtml = (title, html) => {
    const iframe = document.createElement("iframe");
    iframe.style.position = "fixed";
    iframe.style.right = "0";
    iframe.style.bottom = "0";
    iframe.style.width = "0";
    iframe.style.height = "0";
    iframe.style.border = "0";
    iframe.style.visibility = "hidden";
    iframe.setAttribute("aria-hidden", "true");
    document.body.appendChild(iframe);

    const doc = iframe.contentWindow?.document;
    if (!doc) {
      iframe.remove();
      showAlert("No se pudo preparar la impresión.", "warning");
      return;
    }

    const page = buildPrintPage(title, html);

    let printed = false;
    const doPrint = () => {
      if (printed) return;
      printed = true;
      try {
        iframe.contentWindow.focus();
        iframe.contentWindow.print();
      } finally {
        window.setTimeout(() => iframe.remove(), 1000);
      }
    };

    doc.open();
    doc.write(page);
    doc.close();
    doPrint();
  };

  const openPrintWindow = (title) => {
    const w = window.open("", "_blank");
    if (!w) return null;
    w.document.open();
    w.document.write(buildPrintPage(title, `<div class="muted">Cargando...</div>`));
    w.document.close();
    return w;
  };

  const printIntoWindow = (w, title, html) => {
    if (!w) return;
    w.document.open();
    w.document.write(buildPrintPage(title, html));
    w.document.close();
    w.focus();
    w.print();
  };

  const parseMedScheduleText = (text) => {
    const lines = String(text || "")
      .split("\n")
      .map((l) => l.trim())
      .filter(Boolean);
    const items = [];
    for (const line of lines) {
      const cleaned = line.replace(/^[\-\u2022]\s*/, "").trim();
      const sep = cleaned.includes(" — ") ? " — " : cleaned.includes(" - ") ? " - " : cleaned.includes(" – ") ? " – " : null;
      if (!sep) {
        items.push({ name: cleaned, times: "" });
        continue;
      }
      const idx = cleaned.indexOf(sep);
      const name = cleaned.slice(0, idx).trim();
      const times = cleaned.slice(idx + sep.length).trim();
      if (name) items.push({ name, times });
    }
    return items;
  };

  const syncMedTextFromList = () => {
    if (!formHistory?.elements?.medicamentos) return;
    formHistory.elements.medicamentos.value = medScheduleState.items
      .map((it) => {
        const name = String(it.name || "").trim();
        const times = String(it.times || "").trim();
        if (!name) return "";
        return times ? `${name} - ${times}` : name;
      })
      .filter(Boolean)
      .join("\n");
  };

  const renderMedScheduleList = () => {
    if (!medScheduleList) return;
    if (!medScheduleState.items.length) {
      medScheduleList.innerHTML = "";
      return;
    }
    medScheduleList.innerHTML = medScheduleState.items
      .map((it, idx) => {
        const name = escapeHtml(it.name || "");
        const times = String(it.times || "").trim();
        const timesHtml = times ? ` <span class="text-muted">(${escapeHtml(times)})</span>` : "";
        return `
          <div class="d-flex align-items-center justify-content-between gap-2 border rounded px-2 py-1">
            <div class="small"><span class="fw-semibold">${name}</span>${timesHtml}</div>
            <button class="btn btn-outline-danger btn-sm py-0" type="button" data-med-remove="${idx}">x</button>
          </div>
        `;
      })
      .join("");
  };

  const togglePatientHeaderButtons = (tabId) => {
    const isPatients = tabId === "tabPatients";
    const isAnalisis = tabId === "tabAnalisis";
    const isHistoria = tabId === "tabHistoria";
    document.getElementById("btnAddPatient").classList.toggle("d-none", !isPatients);
    if (btnNewAnalisis) btnNewAnalisis.classList.toggle("d-none", !isAnalisis);
    if (btnNewHistoria) btnNewHistoria.classList.toggle("d-none", !isHistoria);
  };

  const getDoctorSpecialties = () => {
    const set = new Set();
    for (const d of state.doctors || []) {
      const sp = normalizeStr(d.especialidad || "");
      if (sp) set.add(sp);
    }
    return Array.from(set).sort((a, b) => a.localeCompare(b));
  };

  const fillAppointmentSpecialtySelect = (selected = "") => {
    if (!selectAppointmentSpecialty) return;
    const items = getDoctorSpecialties().map((s) => ({ id: s, nombre: s }));
    fillSelect(selectAppointmentSpecialty, items, { placeholder: "Seleccioná especialidad..." });
    selectAppointmentSpecialty.value = selected ? String(selected) : "";
  };

  const updateAppointmentDoctorSelect = ({ specialty = null, selectedDoctorId = null } = {}) => {
    const selDoctor = formAppointment?.elements?.doctor_id;
    if (!selDoctor) return;
    const spec = specialty !== null ? String(specialty || "") : String(selectAppointmentSpecialty?.value || "");
    const specNorm = normalizeStr(spec).toLowerCase();
    const doctors = specNorm
      ? (state.doctors || []).filter((d) => normalizeStr(d.especialidad || "").toLowerCase() === specNorm)
      : [];
    fillSelect(selDoctor, doctors, { labelKey: "nombre", placeholder: specNorm ? "Seleccioná médico..." : "Elegí especialidad..." });
    selDoctor.disabled = !specNorm;
    if (selectedDoctorId) selDoctor.value = String(selectedDoctorId);
  };

  function openAppointmentModalForPatient(patientId) {
    if (!ensureWriteAccess()) return;
    formAppointment.reset();
    formAppointment.elements.id.value = "";
    fillSelect(formAppointment.elements.patient_id, state.patients, { labelKey: "nombre" });
    fillAppointmentSpecialtySelect("");
    updateAppointmentDoctorSelect();
    formAppointment.elements.patient_id.value = String(patientId);
    modalAppointment.show();
  }

  const openHistoryModalForPatient = async (patient, tipo = null) => {
    if (!ensureActivePlan()) return;
    formHistory.reset();
    medScheduleState.items = parseMedScheduleText(formHistory.elements?.medicamentos?.value || "");
    if (inputMedName) inputMedName.value = "";
    if (selectMedFreq) selectMedFreq.value = "8";
    renderMedScheduleList();
    formHistory.elements.patient_id.value = String(patient.id);
    if (formHistory.elements.atendido) formHistory.elements.atendido.value = "0";
    if (tipo) {
      formHistory.elements.tipo.value = tipo;
    }
    historyTitle.textContent = `Historial clínico - ${patient.nombre}`;
    historyMeta.textContent = `${patient.dni} · ${patient.telefono}`;
    if (btnHistoryNewAppt) btnHistoryNewAppt.onclick = () => openAppointmentModalForPatient(patient.id);
    modalHistory.show();
    historyList.innerHTML = `<div class="text-muted small">Cargando...</div>`;
    try {
      const items = await fetchHistory(patient.id);
      historyCache.set(Number(patient.id), items);
      renderHistoryItems(
        historyList,
        items.filter((x) => String(x.tipo || "").toLowerCase() !== "analisis")
      );
    } catch (err) {
      historyList.innerHTML = "";
      showAlert(err.message, "danger");
    }
  };

  const refreshAnalisisTab = async () => {
    if (!analisisList || !selAnalisis) return;
    const patientId = Number(selAnalisis.value || 0);
    if (!patientId) {
      analisisList.innerHTML = `<div class="text-muted small">Seleccioná un paciente</div>`;
      return;
    }
    analisisList.innerHTML = `<div class="text-muted small">Cargando...</div>`;
    try {
      const items = await fetchHistory(patientId);
      renderHistoryGrid(
        analisisList,
        items.filter((x) => String(x.tipo || "").toLowerCase() === "analisis")
      );
    } catch (err) {
      analisisList.innerHTML = "";
      showAlert(err.message, "danger");
    }
  };

  const refreshHistoryTab = async () => {
    if (!historyTabList || !selHistory) return;
    const patientId = Number(selHistory.value || 0);
    if (!patientId) {
      historyTabList.innerHTML = `<div class="text-muted small">Seleccioná un paciente</div>`;
      renderHistorySummary(historySummary, null);
      return;
    }
    historyTabList.innerHTML = `<div class="text-muted small">Cargando...</div>`;
    if (historySummary) historySummary.innerHTML = `<div class="text-muted small">Cargando...</div>`;
    try {
      const items = await fetchHistory(patientId);
      historyCache.set(patientId, items);
      const filtered = filterHistoriaItems(items);
      const patient = state.patients.find((p) => Number(p.id) === patientId) || null;
      const summary = buildHistorySummary(patient, items);
      renderHistorySummary(historySummary, summary);
      renderHistoryGrid(historyTabList, filtered);
    } catch (err) {
      historyTabList.innerHTML = "";
      renderHistorySummary(historySummary, null);
      showAlert(err.message, "danger");
    }
  };

  document.getElementById("btnAddPatient").addEventListener("click", () => {
    if (!ensureWriteAccess()) return;
    formPatient.reset();
    formPatient.elements.id.value = "";
    document.getElementById("modalPatientTitle").textContent = "Nuevo paciente";
    modalPatient.show();
  });

  if (patientsTabs) {
    patientsTabs.addEventListener("shown.bs.tab", (e) => {
      const tabId = e.target?.getAttribute("data-bs-target")?.replace("#", "") || "tabPatients";
      togglePatientHeaderButtons(tabId);
      if (tabId === "tabAnalisis") refreshAnalisisTab();
      if (tabId === "tabHistoria") refreshHistoryTab();
    });
    togglePatientHeaderButtons("tabPatients");
  }

  if (selAnalisis) {
    selAnalisis.addEventListener("change", () => refreshAnalisisTab());
  }
  if (selHistory) {
    selHistory.addEventListener("change", () => refreshHistoryTab());
  }

  const medsTextarea = formHistory?.elements?.medicamentos || null;
  if (btnAddMedSchedule) {
    const addMed = () => {
      const name = String(inputMedName?.value || "").trim();
      const freq = String(selectMedFreq?.value || "").trim();
      const timesMap = {
        "4": "08:00, 12:00, 16:00, 20:00",
        "8": "08:00, 16:00",
        "12": "08:00, 20:00",
        "24": "08:00",
      };
      const times = timesMap[freq] || "08:00";
      if (!name) return;
      medScheduleState.items.push({ name, times });
      syncMedTextFromList();
      renderMedScheduleList();
      if (inputMedName) inputMedName.value = "";
      inputMedName?.focus();
    };
    btnAddMedSchedule.addEventListener("click", addMed);
    inputMedName?.addEventListener("keydown", (e) => {
      if (e.key !== "Enter") return;
      e.preventDefault();
      addMed();
    });
  }
  if (medScheduleList) {
    medScheduleList.addEventListener("click", (e) => {
      const btn = e.target.closest("[data-med-remove]");
      if (!btn) return;
      const idx = Number(btn.getAttribute("data-med-remove"));
      if (!Number.isFinite(idx) || idx < 0) return;
      medScheduleState.items.splice(idx, 1);
      syncMedTextFromList();
      renderMedScheduleList();
    });
  }
  if (medsTextarea) {
    medsTextarea.addEventListener("blur", () => {
      medScheduleState.items = parseMedScheduleText(medsTextarea.value);
      renderMedScheduleList();
    });
  }

  const filterHistoriaItems = (items) => (items || []).filter((x) => String(x.tipo || "").toLowerCase() !== "analisis");

  const buildHistoriaBoletaHtml = (patient, summary, items) => {
    const logoUrl = new URL("LogoSass.png", window.location.href).href;
    const printedAt = new Date().toLocaleString();
    const meta = [
      state.clinic?.nombre ? `<div class="item"><span class="muted">Clínica:</span> ${escapeHtml(state.clinic.nombre)}</div>` : "",
      `<div class="item"><span class="muted">Fecha:</span> ${escapeHtml(printedAt)}</div>`,
      `<div class="item"><span class="muted">Paciente:</span> ${escapeHtml(patient?.nombre || "")}</div>`,
      `<div class="item"><span class="muted">DNI:</span> ${escapeHtml(patient?.dni || "")}</div>`,
      `<div class="item"><span class="muted">Tel:</span> ${escapeHtml(patient?.telefono || "")}</div>`,
    ]
      .filter(Boolean)
      .join("");

    const last = summary?.last || {};
    const lastAtendido = Number(last.atendido || 0) === 1 ? "Sí" : "No";
    const lastAtendidoClass = Number(last.atendido || 0) === 1 ? "badge badge-ok" : "badge badge-no";
    const medsToParse = normalizeStr(last.meds || "");
    const parsedMeds = parseMedScheduleText(medsToParse);
    const medsHtml = parsedMeds.length
      ? `<ul class="mb-0 ps-3">${parsedMeds
          .map((m) => `<li>${escapeHtml(m.name)}${m.times ? ` <span class="muted">(${escapeHtml(m.times)})</span>` : ""}</li>`)
          .join("")}</ul>`
      : medsToParse
        ? `<div class="pre">${escapeHtml(medsToParse)}</div>`
        : `<div class="muted">-</div>`;

    const rows = (items || []).map((it) => {
      const detalle = String(it.descripcion || "");
      const meds = it.medicamentos ? String(it.medicamentos) : String(it.tipo || "").toLowerCase() === "medicamento" ? String(it.descripcion || "") : "";
      const dx = it.diagnostico ? String(it.diagnostico) : "";
      const doc = it.doctor_nombre || it.created_by_nombre || "";
      const atendido = Number(it.atendido || 0) === 1 ? "Sí" : "No";
      return `
        <tr>
          <td>${escapeHtml(formatDateTime(it.fecha))}</td>
          <td>${escapeHtml(atendido)}</td>
          <td>${escapeHtml(doc)}</td>
          <td>${escapeHtml(dx)}</td>
          <td>${escapeHtml(meds)}</td>
          <td>${escapeHtml(detalle)}</td>
        </tr>
      `;
    });

    return `
      <div class="boleta-header">
        <img class="boleta-logo" src="${escapeHtml(logoUrl)}" alt="Logo">
        <div>
          <div class="boleta-title">Historia Clínica</div>
          <div class="boleta-meta">${meta}</div>
        </div>
      </div>
      <h2>Última atención</h2>
      <table class="kv">
        <tr><td class="k">Fecha</td><td>${escapeHtml(last.fecha ? formatDateTime(last.fecha) : "-")}</td></tr>
        <tr><td class="k">Médico</td><td>${escapeHtml(summary?.doctor || "-")}</td></tr>
        <tr><td class="k">Atendido</td><td><span class="${lastAtendidoClass}">${escapeHtml(lastAtendido)}</span></td></tr>
        <tr><td class="k">Diagnóstico</td><td>${escapeHtml(summary?.diagnostico || "-")}</td></tr>
        <tr><td class="k">Medicamento y horarios</td><td>${medsHtml}</td></tr>
        <tr><td class="k">Descripción</td><td>${last.descripcion ? `<div class="pre">${escapeHtml(String(last.descripcion))}</div>` : `<div class="muted">-</div>`}</td></tr>
      </table>

      <h2>Historial</h2>
      ${
        rows.length
          ? `<table>
              <thead>
                <tr>
                  <th>Fecha</th>
                  <th>Atendido</th>
                  <th>Médico</th>
                  <th>Diagnóstico</th>
                  <th>Medicamento y horarios</th>
                  <th>Descripción</th>
                </tr>
              </thead>
              <tbody>${rows.join("")}</tbody>
            </table>`
          : `<div class="muted">Sin registros</div>`
      }
    `;
  };

  const buildInformeClinicoHtml = (patient, summary, text) => {
    const logoUrl = new URL("LogoSass.png", window.location.href).href;
    const printedAt = new Date().toLocaleString();
    const p = patient || {};
    const last = summary?.last || {};
    const atendido = Number(last.atendido || 0) === 1 ? "Sí" : "No";
    const atendidoClass = Number(last.atendido || 0) === 1 ? "badge badge-ok" : "badge badge-no";

    return `
      <div class="report-header">
        <img class="report-logo" src="${escapeHtml(logoUrl)}" alt="Logo">
        <div class="report-title">INFORME CLÍNICO</div>
      </div>
      <div class="report-subtitle">
        ${state.clinic?.nombre ? escapeHtml(state.clinic.nombre) : ""}
        ${state.clinic?.nombre ? " · " : ""}${escapeHtml(printedAt)}
      </div>

      <div class="report-box">
        <div class="report-patient">
          <div><span class="muted">Paciente:</span> <strong>${escapeHtml(p.nombre || "")}</strong></div>
          <div><span class="muted">DNI:</span> <strong>${escapeHtml(p.dni || "")}</strong></div>
          <div><span class="muted">Tel:</span> <strong>${escapeHtml(p.telefono || "")}</strong></div>
          <div><span class="muted">Fecha:</span> <strong>${escapeHtml(last.fecha ? formatDateTime(last.fecha) : "-")}</strong></div>
          <div><span class="muted">Atendido:</span> <strong><span class="${atendidoClass}">${escapeHtml(atendido)}</span></strong></div>
          <div><span class="muted">Médico:</span> <strong>${escapeHtml(summary?.doctor || "-")}</strong></div>
          <div><span class="muted">Diagnóstico:</span> <strong>${escapeHtml(summary?.diagnostico || "-")}</strong></div>
        </div>

        <div class="report-body">
          <div class="pre">${escapeHtml(String(text || ""))}</div>
        </div>
      </div>
    `;
  };

  const printHistoriaBoleta = ({ hintPdf = false } = {}) => {
    const patientId = Number(selHistory?.value || 0);
    const patient = state.patients.find((p) => Number(p.id) === patientId);
    if (!patientId || !patient) {
      showAlert("Seleccioná un paciente.", "warning");
      return;
    }
    const itemsAll = historyCache.get(patientId);
    if (!itemsAll) {
      refreshHistoryTab();
      showAlert("Cargando historial... volvé a apretar PDF cuando termine.", "secondary");
      return;
    }
    const items = filterHistoriaItems(itemsAll);
    const summary = buildHistorySummary(patient, items);
    const html = buildHistoriaBoletaHtml(patient, summary, items);
    const title = `Historia clínica - ${patient.nombre}`;
    const w = openPrintWindow(title);
    if (!w) {
      showAlert("No se pudo abrir la factura. Permití las ventanas emergentes.", "warning");
      return;
    }
    printIntoWindow(w, title, html);
    if (hintPdf) showAlert("En la ventana de impresión, elegí “Guardar como PDF”.", "secondary");
  };

  if (btnPdfHistory) {
    btnPdfHistory.addEventListener("click", (e) => {
      e.preventDefault();
      printHistoriaBoleta({ hintPdf: true });
    });
  }
  if (btnPrintHistory) {
    btnPrintHistory.addEventListener("click", (e) => {
      e.preventDefault();
      printHistoriaBoleta();
    });
  }
  if (btnGenerateReport) {
    btnGenerateReport.addEventListener("click", async () => {
      const patientId = Number(selHistory?.value || 0);
      const patient = state.patients.find((p) => Number(p.id) === patientId);
      if (!patientId || !patient) {
        showAlert("Seleccioná un paciente.", "warning");
        return;
      }
      try {
        const itemsAll = await fetchHistory(patientId);
        historyCache.set(patientId, itemsAll);
        const items = filterHistoriaItems(itemsAll);
        const summary = buildHistorySummary(patient, items);
        const text = buildReportText(summary, items);
        if (historyReportText) historyReportText.value = text;
        reportContext.patient = patient;
        reportContext.summary = summary;
        const title = document.getElementById("modalHistoryReportTitle");
        if (title) title.textContent = `Informe - ${patient.nombre}`;
        if (modalHistoryReport) modalHistoryReport.show();
      } catch (err) {
        showAlert(err.message, "danger");
      }
    });
  }
  if (btnCopyHistoryReport) {
    btnCopyHistoryReport.addEventListener("click", async () => {
      const text = historyReportText?.value || "";
      if (!text) return;
      try {
        await navigator.clipboard.writeText(text);
        showAlert("Informe copiado", "secondary");
      } catch {
        try {
          historyReportText.focus();
          historyReportText.select();
          document.execCommand("copy");
          showAlert("Informe copiado", "secondary");
        } catch {
          showAlert("No se pudo copiar.", "warning");
        }
      }
    });
  }
  if (btnPrintHistoryReport) {
    btnPrintHistoryReport.addEventListener("click", () => {
      const text = historyReportText?.value || "";
      const patientId = Number(selHistory?.value || 0);
      const patient = state.patients.find((p) => Number(p.id) === patientId) || null;

      if (!patientId || !patient) {
        showAlert("Seleccioná un paciente.", "warning");
        return;
      }

      const itemsAll = historyCache.get(patientId);
      if (!itemsAll) {
        refreshHistoryTab();
        showAlert("Cargando historial... volvé a apretar Imprimir cuando termine.", "secondary");
        return;
      }

      const items = filterHistoriaItems(itemsAll);
      const summary = buildHistorySummary(patient, items);
      const bodyText = text || buildReportText(summary, items);
      reportContext.patient = patient;
      reportContext.summary = summary;
      const html = buildInformeClinicoHtml(patient, summary, bodyText);
      printHtml("Informe clínico", html);
    });
  }
  if (btnNewAnalisis) {
    btnNewAnalisis.addEventListener("click", async () => {
      const patientId = Number(selAnalisis?.value || 0);
      const patient = state.patients.find((p) => Number(p.id) === patientId);
      if (!patient) {
        showAlert("Seleccioná un paciente.", "warning");
        return;
      }
      if (selAnalisisPatientModal) selAnalisisPatientModal.value = String(patient.id);
      if (selAnalisisCategoria) selAnalisisCategoria.value = selAnalisisCategoria.value || "sangre";
      renderAnalisisOpciones(selAnalisisCategoria?.value || "sangre");
      if (formAnalisis?.elements?.fecha) formAnalisis.elements.fecha.value = toDateTimeLocalValue(new Date());
      const title = document.getElementById("modalAnalisisTitle");
      if (title) title.textContent = `Nuevo análisis - ${patient.nombre}`;
      modalAnalisis?.show();
    });
  }
  if (btnNewHistoria) {
    btnNewHistoria.addEventListener("click", async () => {
      const patientId = Number(selHistory?.value || 0);
      const patient = state.patients.find((p) => Number(p.id) === patientId);
      if (!patient) {
        showAlert("Seleccioná un paciente.", "warning");
        return;
      }
      await openHistoryModalForPatient(patient, "nota");
      formHistory.elements.descripcion.focus();
    });
  }
  if (selAnalisisCategoria) {
    selAnalisisCategoria.addEventListener("change", () => {
      renderAnalisisOpciones(selAnalisisCategoria.value);
    });
  }
  if (formAnalisis) {
    formAnalisis.addEventListener("submit", async (e) => {
      e.preventDefault();
      if (!ensureWriteAccess()) return;
      const fd = new FormData(formAnalisis);
      const raw = Object.fromEntries(fd.entries());
      const patientId = Number(raw.patient_id || 0);
      if (!patientId) return;

      const categoria = String(raw.analisis_categoria || "").trim();
      const descripcion = String(raw.descripcion || "").trim();
      const items = Array.from(formAnalisis.querySelectorAll('input[name="analisis_items"]:checked')).map((x) => String(x.value));
      if (!categoria) {
        showAlert("Seleccioná el tipo de estudio.", "warning");
        return;
      }
      if (!items.length) {
        showAlert("Seleccioná al menos un análisis.", "warning");
        return;
      }

      const data = {
        patient_id: patientId,
        tipo: "analisis",
        fecha: raw.fecha || "",
        descripcion,
        analisis_categoria: categoria,
        items,
        doctor_id: raw.doctor_id || "",
      };

      try {
        await apiFetch(`ajax/patients.php?history=${encodeURIComponent(String(patientId))}`, { method: "POST", body: data });
        showAlert("Análisis guardado", "success");
        formAnalisis.reset();
        if (selAnalisisCategoria) selAnalisisCategoria.value = "sangre";
        renderAnalisisOpciones(selAnalisisCategoria?.value || "sangre");
        modalAnalisis?.hide();
        if (Number(selAnalisis?.value || 0) === patientId) await refreshAnalisisTab();
        if (Number(selHistory?.value || 0) === patientId) await refreshHistoryTab();
      } catch (err) {
        showAlert(err.message, "danger");
      }
    });
  }

  document.getElementById("modalHistory").addEventListener("click", (e) => {
    const btn = e.target.closest("[data-history-type]");
    if (!btn) return;
    formHistory.elements.tipo.value = btn.dataset.historyType || "nota";
    formHistory.elements.descripcion.focus();
  });

  document.getElementById("patientsBody").addEventListener("click", async (e) => {
    const btn = e.target.closest("button");
    if (!btn) return;
    const id = Number(btn.dataset.id);
    const action = btn.dataset.action;
    const item = state.patients.find((p) => Number(p.id) === id);
    if (!item) return;

    if (action === "new-appt") {
      openAppointmentModalForPatient(item.id);
      return;
    }

    if (action === "whatsapp") {
      const phone = normalizePhone(item.telefono || "");
      if (!phone) {
        showAlert("El paciente no tiene teléfono cargado.", "warning");
        return;
      }

      const appt = nextAppointmentForPatient(item.id);
      const when = appt?._date ? appt._date.toLocaleString("es-AR") : "";
      const msg = appt
        ? `Hola ${item.nombre}, recordatorio: tu turno es el ${when} con ${appt.doctor_nombre}.`
        : `Hola ${item.nombre}, recordatorio de turno.`;

      const url = `https://wa.me/${phone}?text=${encodeURIComponent(msg)}`;
      window.open(url, "_blank", "noopener");
      return;
    }

    if (action === "edit") {
      if (!ensureWriteAccess()) return;
      formPatient.elements.id.value = String(item.id);
      formPatient.elements.nombre.value = item.nombre;
      formPatient.elements.dni.value = item.dni;
      formPatient.elements.telefono.value = item.telefono;
      document.getElementById("modalPatientTitle").textContent = "Editar paciente";
      modalPatient.show();
      return;
    }
    if (action === "delete") {
      if (!ensureWriteAccess()) return;
      if (!confirm("¿Borrar paciente?")) return;
      try {
        await apiFetch(`ajax/patients.php?id=${encodeURIComponent(String(id))}`, { method: "DELETE" });
        await refreshAll();
        showAlert("Paciente borrado", "secondary");
      } catch (err) {
        showAlert(err.message, "danger");
      }
    }
  });

  formHistory.addEventListener("submit", async (e) => {
    e.preventDefault();
    if (!ensureWriteAccess()) return;
    const fd = new FormData(formHistory);
    const raw = Object.fromEntries(fd.entries());
    const patientId = Number(raw.patient_id || 0);
    if (!patientId) return;
    const tipo = String(raw.tipo || "nota").toLowerCase();
    if (tipo === "analisis") {
      showAlert("Usá 'Nuevo análisis' en la pestaña Análisis.", "warning");
      return;
    }
    const categoria = String(raw.analisis_categoria || "").trim();
    const descripcion = String(raw.descripcion || "").trim();
    const medicamentos = String(raw.medicamentos || "").trim();
    const diagnostico = String(raw.diagnostico || "").trim();
    const atendido = Number(raw.atendido || 0) === 1 ? 1 : 0;
    const items =
      tipo === "analisis"
        ? Array.from(formHistory.querySelectorAll('input[name="analisis_items"]:checked')).map((x) => String(x.value))
        : [];

    const data = {
      patient_id: patientId,
      tipo,
      descripcion,
      analisis_categoria: categoria,
      items,
      medicamentos,
      diagnostico,
      atendido,
      doctor_id: raw.doctor_id || "",
    };
    try {
      await apiFetch(`ajax/patients.php?history=${encodeURIComponent(String(patientId))}`, { method: "POST", body: data });
      showAlert("Historial guardado", "success");
      formHistory.elements.descripcion.value = "";
      if (tipo === "analisis") {
        formHistory.querySelectorAll('input[name="analisis_items"]').forEach((x) => (x.checked = false));
      }
      try {
        const items = await fetchHistory(patientId);
        historyCache.set(patientId, items);
        renderHistoryItems(historyList, items);
        if (Number(selAnalisis?.value || 0) === patientId) {
          renderHistoryGrid(
            analisisList,
            items.filter((x) => String(x.tipo || "").toLowerCase() === "analisis")
          );
        }
        if (Number(selHistory?.value || 0) === patientId) {
          renderHistoryGrid(historyTabList, filterHistoriaItems(items));
          const patient = state.patients.find((p) => Number(p.id) === patientId) || null;
          renderHistorySummary(historySummary, buildHistorySummary(patient, items));
        }
      } catch (err) {
        showAlert(err.message, "danger");
      }
    } catch (err) {
      showAlert(err.message, "danger");
    }
  });

  formPatient.addEventListener("submit", async (e) => {
    e.preventDefault();
    if (!ensureWriteAccess()) return;
    const data = Object.fromEntries(new FormData(formPatient).entries());
    const id = data.id ? Number(data.id) : null;
    try {
      if (id) {
        await apiFetch(`ajax/patients.php?id=${encodeURIComponent(String(id))}`, { method: "PUT", body: data });
        showAlert("Paciente actualizado", "success");
      } else {
        await apiFetch("ajax/patients.php", { method: "POST", body: data });
        showAlert("Paciente creado", "success");
      }
      modalPatient.hide();
      await refreshAll();
    } catch (err) {
      showAlert(err.message, "danger");
    }
  });

  const modalAppointment = new bootstrap.Modal("#modalAppointment");
  const formAppointment = document.getElementById("formAppointment");
  document.getElementById("btnAddAppointment").addEventListener("click", async () => {
    if (!ensureWriteAccess()) return;
    formAppointment.reset();
    formAppointment.elements.id.value = "";
    fillSelect(formAppointment.elements.patient_id, state.patients, { labelKey: "nombre" });
    fillAppointmentSpecialtySelect("");
    updateAppointmentDoctorSelect();
    modalAppointment.show();
  });
  if (selectAppointmentSpecialty) {
    selectAppointmentSpecialty.addEventListener("change", () => {
      updateAppointmentDoctorSelect();
    });
  }

  const modalDoctor = new bootstrap.Modal("#modalDoctor");
  const formDoctor = document.getElementById("formDoctor");
  document.getElementById("btnAddDoctor").addEventListener("click", () => {
    if (!ensureWriteAccess()) return;
    formDoctor.reset();
    formDoctor.elements.id.value = "";
    document.getElementById("modalDoctorTitle").textContent = "Nuevo médico";
    modalDoctor.show();
  });

  document.getElementById("doctorsBody").addEventListener("click", async (e) => {
    const btn = e.target.closest("button");
    if (!btn) return;
    const action = btn.dataset.action;
    const id = Number(btn.dataset.id);
    const item = state.doctors.find((d) => Number(d.id) === id);
    if (!item) return;

    if (action === "edit-doctor") {
      if (!ensureWriteAccess()) return;
      formDoctor.elements.id.value = String(item.id);
      formDoctor.elements.nombre.value = item.nombre || "";
      formDoctor.elements.matricula.value = item.matricula || "";
      formDoctor.elements.telefono.value = item.telefono || "";
      formDoctor.elements.dni.value = item.dni || "";
      formDoctor.elements.email.value = item.email || "";
      formDoctor.elements.especialidad.value = item.especialidad || "";
      document.getElementById("modalDoctorTitle").textContent = "Editar médico";
      modalDoctor.show();
      return;
    }

    if (action === "delete-doctor") {
      if (!ensureWriteAccess()) return;
      if (!confirm("¿Borrar médico?")) return;
      try {
        await apiFetch(`ajax/doctors.php?id=${encodeURIComponent(String(id))}`, { method: "DELETE" });
        await refreshAll();
        showAlert("Médico borrado", "secondary");
      } catch (err) {
        showAlert(err.message, "danger");
      }
    }
  });

  formDoctor.addEventListener("submit", async (e) => {
    e.preventDefault();
    if (!ensureWriteAccess()) return;
    const data = Object.fromEntries(new FormData(formDoctor).entries());
    const id = data.id ? Number(data.id) : null;
    try {
      if (id) {
        await apiFetch(`ajax/doctors.php?id=${encodeURIComponent(String(id))}`, { method: "PUT", body: data });
        showAlert("Médico actualizado", "success");
      } else {
        await apiFetch("ajax/doctors.php", { method: "POST", body: data });
        showAlert("Médico creado", "success");
      }
      modalDoctor.hide();
      await refreshAll();
    } catch (err) {
      showAlert(err.message, "danger");
    }
  });

  document.getElementById("appointmentsBody").addEventListener("click", async (e) => {
    const btn = e.target.closest("button");
    if (!btn) return;
    const action = btn.dataset.action;
    const id = Number(btn.dataset.id);
    const item = state.appointments.find((a) => Number(a.id) === id);
    if (!item) return;
    if (!ensureWriteAccess()) return;

    if (action === "edit-appt") {
      formAppointment.reset();
      formAppointment.elements.id.value = String(item.id);
      fillSelect(formAppointment.elements.patient_id, state.patients, { labelKey: "nombre" });
      formAppointment.elements.patient_id.value = String(item.patient_id);
      const doctor = state.doctors.find((d) => Number(d.id) === Number(item.doctor_id)) || null;
      const specialty = doctor ? normalizeStr(doctor.especialidad || "") : "";
      fillAppointmentSpecialtySelect(specialty);
      updateAppointmentDoctorSelect({ specialty, selectedDoctorId: item.doctor_id });
      formAppointment.elements.estado.value = String(item.estado || "pending");
      const raw = String(item.fecha || "").replace(" ", "T");
      formAppointment.elements.fecha.value = raw.length >= 16 ? raw.slice(0, 16) : raw;
      modalAppointment.show();
      return;
    }

    if (action === "delete-appt") {
      if (!confirm("¿Borrar turno?")) return;
      try {
        await apiFetch(`ajax/appointments.php?id=${encodeURIComponent(String(id))}`, { method: "DELETE" });
        await refreshAll();
        showAlert("Turno borrado", "secondary");
      } catch (err) {
        showAlert(err.message, "danger");
      }
    }
  });

  formAppointment.addEventListener("submit", async (e) => {
    e.preventDefault();
    if (!ensureWriteAccess()) return;
    const data = Object.fromEntries(new FormData(formAppointment).entries());
    const id = data.id ? Number(data.id) : null;
    try {
      if (id) {
        await apiFetch(`ajax/appointments.php?id=${encodeURIComponent(String(id))}`, { method: "PUT", body: data });
        showAlert("Turno actualizado", "success");
      } else {
        await apiFetch("ajax/appointments.php", { method: "POST", body: data });
        showAlert("Turno creado", "success");
      }
      modalAppointment.hide();
      await refreshAll();
    } catch (err) {
      showAlert(err.message, "danger");
    }
  });

  setSidebarActive("dashboard");
}

boot();
