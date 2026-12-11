// ══════════════════════════════════════════════════════════
// core.js — Núcleo: globales, sidebar, auth, API, paginación, toast, modal, helpers
// Extraído de dashboard.js líneas 1-272
// ══════════════════════════════════════════════════════════

// ── GLOBALES ─────────────────────────────────────────────────

// Instalar como aplicación (PWA): registra el Service Worker.
// Solo funciona en contexto seguro: localhost o HTTPS (Tailscale).
if ('serviceWorker' in navigator) {
  window.addEventListener('load', () => {
    navigator.serviceWorker.register('/admin/sw.js', { scope: '/admin/' }).catch(() => {});
  });
}

// ── MAPA MÓDULO → GRUPO ──────────────────────────────────────
const MODULE_GROUP = {
  usuarios: 'admin', roles: 'admin', backups: 'admin',
  clientes: 'operaciones', inventario: 'operaciones', compras: 'operaciones',
  proveedores: 'operaciones', ordenes: 'operaciones', solicitudes: 'operaciones',
  vehiculos: 'operaciones', requisiciones: 'operaciones',
  cotizaciones: 'comercial', facturacion: 'comercial', cai: 'comercial',
  libro_ventas: 'comercial', pagos: 'comercial', gastos: 'comercial', catalogo: 'comercial',
  movimientos: 'comercial',
  planillas: 'rrhh', vacaciones: 'rrhh', carnets: 'rrhh',
  reportes: 'analisis',
};

function toggleGrupo(grpId, forceOpen = null) {
  // En modo mini: expandir sidebar completo primero
  if (document.body.classList.contains('sb-mini') && forceOpen !== false) {
    document.body.classList.remove('sb-mini');
  }

  const grp    = document.getElementById('grp-' + grpId);
  const header = grp?.querySelector('.nav-group-header');
  const body   = grp?.querySelector('.nav-group-body');
  if (!grp || !header || !body) return;

  const isOpen = body.classList.contains('open');
  const shouldOpen = forceOpen !== null ? forceOpen : !isOpen;

  if (shouldOpen) {
    body.classList.add('open');
    header.classList.add('open');
  } else {
    body.classList.remove('open');
    header.classList.remove('open');
  }
}

function marcarGrupoActivo(modulo) {
  document.querySelectorAll('.nav-group').forEach(g => g.classList.remove('has-active'));
  const grpId = MODULE_GROUP[modulo];
  if (!document.body.classList.contains('sb-mini')) {
    document.querySelectorAll('.nav-group-body').forEach(b => b.classList.remove('open'));
    document.querySelectorAll('.nav-group-header').forEach(h => h.classList.remove('open'));
  }
  if (grpId) {
    const grp = document.getElementById('grp-' + grpId);
    if (grp) {
      grp.classList.add('has-active');
      if (!document.body.classList.contains('sb-mini')) toggleGrupo(grpId, true);
    }
  }
}
let materialRapidoCallback = false;
let materialRapidoNombre   = '';
let vehiculoRapidoCallback  = false;
let vehiculoRapidoClienteId = null;
let currentCotId           = null;

// ── AUTH ─────────────────────────────────────────────────────
// La empresa activa vive en la sesión del servidor (sesiones_admin).
// Aquí solo se GUARDA una copia para mostrarla; NUNCA se envía en
// los fetch de datos: el servidor la lee de la sesión con empresaActiva().
const token  = localStorage.getItem('sm_token') || '';
const nombre = localStorage.getItem('sm_nombre') || '—';
const rol    = localStorage.getItem('sm_rol')    || '—';
const empresaActiva = localStorage.getItem('sm_empresa_activa') || '';
const empresaNombre = localStorage.getItem('sm_empresa_nombre') || '';
document.getElementById('sidebarNombre').textContent = nombre;
document.getElementById('sidebarRol').textContent    = rol;
if (!token) { window.location.href = 'login.html'; }
fetch('controllers/AuthController.php?action=verificar', { credentials:'include' })
  .then(r => r.json()).then(d => {
    if (!d.ok) { localStorage.clear(); window.location.href='login.html'; return; }
    if (d.empresa_activa) localStorage.setItem('sm_empresa_activa', d.empresa_activa);
    if (d.empresa_nombre) localStorage.setItem('sm_empresa_nombre', d.empresa_nombre);
  });

// ── SELECTOR DE EMPRESA ──────────────────────────────────────
// Único punto donde la empresa viaja al servidor: la acción
// cambiar_empresa del AuthController (POST JSON). Cambia la empresa
// activa de la sesión sin cerrar sesión ni pedir la clave.
async function cambiarEmpresa(empresaId) {
  const r = await api('controllers/AuthController.php?action=cambiar_empresa', { method:'POST', body: JSON.stringify({ empresa_id: +empresaId }) });
  if (r.ok && r.data.ok) {
    localStorage.setItem('sm_empresa_activa', r.data.empresa_activa);
    localStorage.setItem('sm_empresa_nombre', r.data.empresa_nombre);
    window.location.reload();
  } else {
    toast(r.data?.error || 'No se pudo cambiar de empresa.', 'error');
    // Devolver AMBOS selectores a la empresa activa real.
    const guardada = localStorage.getItem('sm_empresa_activa');
    const sel = document.getElementById('selEmpresa');
    if (sel && guardada) sel.value = guardada;
    const selTop = document.getElementById('selEmpresaTop');
    if (selTop && guardada) selTop.value = guardada;
  }
}
document.getElementById('selEmpresa')?.addEventListener('change', function() { cambiarEmpresa(this.value); });
// Selector del topbar (móvil): mismo cambio de empresa que el del sidebar.
document.getElementById('selEmpresaTop')?.addEventListener('change', function() { cambiarEmpresa(this.value); });

// ── MENÚ MÓVIL ───────────────────────────────────────────────
const sidebar = document.getElementById('sidebar');
// ── SIDEBAR ──────────────────────────────────────────────
function isMobile() { return window.innerWidth <= 768; }

function toggleSidebar() {
  document.body.classList.toggle('sb-mini');
}

document.getElementById('btnMenuToggle').addEventListener('click', toggleSidebar);
document.getElementById('btnMenuToggleTop')?.addEventListener('click', toggleSidebar);
document.getElementById('overlay')?.addEventListener('click', () => document.body.classList.add('sb-mini'));

// En mobile arranca colapsado
if (isMobile()) document.body.classList.add('sb-mini');

// Al cruzar el punto de corte (768px) al cambiar tamaño o girar el
// teléfono, el menú debe seguir al tamaño nuevo: cerrado como
// cajón en móvil, abierto en escritorio. Sin esto, achicar la
// ventana dejaba el sidebar de 240px tapando el contenido.
let wasMobile = isMobile();
window.addEventListener('resize', () => {
  const m = isMobile();
  if (m === wasMobile) return;
  wasMobile = m;
  document.body.classList.toggle('sb-mini', m);
});

// ── RELOJ ────────────────────────────────────────────────────
function updateClock() {
  const now = new Date();
  document.getElementById('clock').textContent = now.toLocaleDateString('es-HN') + ' ' + now.toLocaleTimeString('es-HN',{hour:'2-digit',minute:'2-digit',second:'2-digit'});
}
updateClock(); setInterval(updateClock, 1000);

// ── NAVEGACIÓN ───────────────────────────────────────────────
const modTitles = { inicio:'Inicio', clientes:'Clientes', vehiculos:'Vehículos', inventario:'Inventario', requisiciones:'Requisiciones de Materiales', compras:'Compras', proveedores:'Proveedores', ordenes:'Órdenes de Trabajo', solicitudes:'Solicitudes', usuarios:'Usuarios', roles:'Roles y Permisos', empresas:'Datos de la Empresa', cotizaciones:'Cotizaciones', movimientos:'Movimientos', catalogo:'Catálogo de Precios', facturacion:'Facturación', libro_ventas:'Libro de Ventas', vacaciones:'Vacaciones', recibos:'Recibos', asistencia:'Tiempo Extra y Días Faltados', marcaciones:'Asistencia Diaria', backups:'Respaldos de la Base de Datos', carnets:'Carnets de Empleados', gastos:'Gastos DMC / SAR Honduras' };
document.querySelectorAll('.nav-item[data-module]').forEach(el => {
  el.addEventListener('click', function() {
    const mod = this.dataset.module;
    document.querySelectorAll('.nav-item').forEach(n => n.classList.remove('active'));
    document.querySelectorAll('.module').forEach(m => m.classList.remove('active'));
    this.classList.add('active');
    document.getElementById('mod-' + mod).classList.add('active');
    document.getElementById('topbarTitle').textContent = modTitles[mod] || mod;
    document.getElementById('main')?.scrollTo(0, 0);
    window.scrollTo(0, 0);
    marcarGrupoActivo(mod);
    // En mobile colapsar al navegar
    if (isMobile()) document.body.classList.add('sb-mini');
    const loaders = {
      clientes: cargarClientes, vehiculos: cargarVehiculos, inventario: cargarInventario, compras: cargarCompras,
      proveedores: cargarProveedores, ordenes: cargarOrdenes, usuarios: cargarUsuarios,
      solicitudes: () => { if (typeof cargarSolicitudes === 'function') cargarSolicitudes(); },
      carnets: () => { if (typeof cargarCarnets === 'function') cargarCarnets(); },
      backups: () => { if (typeof cargarBackups === 'function') cargarBackups(); },
      roles: cargarRoles, cotizaciones: cargarCotizaciones, facturacion: cargarFacturacion,
      catalogo: cargarCatalogo, requisiciones: cargarRequisiciones,
      movimientos: () => { if (typeof cargarMovimientos === 'function') cargarMovimientos(); },
      libro_ventas: () => {},
      pagos:     () => { if (typeof cargarModuloPagos    === 'function') cargarModuloPagos(); },
      planillas: () => {
        const tab = this.dataset.tab || 'empleados';
        const nombres = { empleados:'Empleados', planillas:'Planillas', resumen:'Resumen Mensual de Planilla', especiales:'14vo y Aguinaldo' };
        document.getElementById('topbarTitle').textContent = nombres[tab] || 'Planilla';
        if (typeof cargarModuloPlanillas === 'function') cargarModuloPlanillas();
        if (typeof switchTabPlanilla === 'function') switchTabPlanilla(tab);
      },
      vacaciones: () => { if (typeof cargarVacaciones=== 'function') cargarVacaciones(); },
      recibos:   () => { if (typeof cargarRecibos === 'function') cargarRecibos(); },
      asistencia: () => { if (typeof cargarAsistencia === 'function') cargarAsistencia(); },
      marcaciones: () => { if (typeof cargarMarcaciones === 'function') cargarMarcaciones(); },
      gastos: () => { initFiltrosGastos(); cargarGastos(); },
      empresas: () => { if (typeof cargarEmpresas === 'function') cargarEmpresas(); },
      reportes:  () => { if (typeof switchReporte === 'function') switchReporte(this.dataset.reporte || reporteActual); },
      cai:       () => cargarModuloCAI(),
    };
    if (loaders[mod]) loaders[mod]();
    if (mod === 'inicio') cargarInicio();
  });
});

// ── LOGOUT ───────────────────────────────────────────────────
document.getElementById('btnLogout').addEventListener('click', async () => {
  await fetch('controllers/AuthController.php?action=logout', { credentials:'include' });
  localStorage.clear(); window.location.href = 'login.html';
});

// ── API ──────────────────────────────────────────────────────
async function api(url, opts = {}) {
  opts.credentials = 'include';
  opts.headers = { 'Content-Type':'application/json', 'X-Requested-With':'XMLHttpRequest', ...(opts.headers||{}) };
  let res;
  try {
    res = await fetch(url, opts);
  } catch (e) {
    return { ok:false, status:0, data:{ error:'No se pudo conectar con el servidor. Verifica tu conexión.' } };
  }
  let data;
  try {
    data = await res.json();
  } catch (e) {
    // El servidor respondió algo que no es JSON (p. ej. sesión vencida y redirigió a login,
    // o un error fatal de PHP). Evita que la excepción quede silenciosa.
    if (res.status === 401 || res.redirected) {
      localStorage.clear();
      window.location.href = 'login.html';
    }
    return { ok:false, status:res.status, data:{ error:'Respuesta inválida del servidor. Tu sesión pudo haber expirado; intenta recargar la página.' } };
  }
  return { ok: res.ok, status: res.status, data };
}


// ══════════════════════════════════════════════════════════
// SISTEMA DE PAGINACIÓN REUTILIZABLE
// ══════════════════════════════════════════════════════════
const PER_PAGE = 10;
const paginaActual = {};
const datosModulo  = {};

function paginar(modulo, rows) {
  datosModulo[modulo] = rows;
  if (!paginaActual[modulo]) paginaActual[modulo] = 1;
  const total  = rows.length;
  const pages  = Math.max(1, Math.ceil(total / PER_PAGE));
  if (paginaActual[modulo] > pages) paginaActual[modulo] = pages;
  const inicio = (paginaActual[modulo] - 1) * PER_PAGE;
  return {
    slice: rows.slice(inicio, inicio + PER_PAGE),
    total, pages, pagina: paginaActual[modulo],
    desde: total ? inicio + 1 : 0,
    hasta: Math.min(inicio + PER_PAGE, total)
  };
}

function renderPaginacion(modulo, pag, contenedorId) {
  if (pag.pages <= 1 && pag.total === 0) return '';
  const cont = document.getElementById(contenedorId);
  if (!cont) return;
  const info = `<span style="color:var(--muted);font-size:12px">Mostrando ${pag.desde}–${pag.hasta} de ${pag.total}</span>`;
  if (pag.pages <= 1) { cont.innerHTML = `<div style="padding:8px 0">${info}</div>`; return; }
  let btns = '';
  // Anterior
  btns += `<button onclick="irPagina('${modulo}',${pag.pagina-1})" ${pag.pagina===1?'disabled':''} class="btn btn-sm btn-secondary">‹</button>`;
  // Páginas
  for (let i = 1; i <= pag.pages; i++) {
    if (pag.pages > 7 && (i > 2 && i < pag.pagina-1)) { if (i===3) btns+='<span style="color:var(--muted);padding:0 4px">…</span>'; continue; }
    if (pag.pages > 7 && (i > pag.pagina+1 && i < pag.pages-1)) { if (i===pag.pagina+2) btns+='<span style="color:var(--muted);padding:0 4px">…</span>'; continue; }
    btns += `<button onclick="irPagina('${modulo}',${i})" class="btn btn-sm ${i===pag.pagina?'btn-primary':'btn-secondary'}">${i}</button>`;
  }
  // Siguiente
  btns += `<button onclick="irPagina('${modulo}',${pag.pagina+1})" ${pag.pagina===pag.pages?'disabled':''} class="btn btn-sm btn-secondary">›</button>`;
  cont.innerHTML = `<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;padding:10px 0">${info}<div style="display:flex;gap:4px;flex-wrap:wrap">${btns}</div></div>`;
}

function irPagina(modulo, pagina) {
  const pages = Math.ceil((datosModulo[modulo]||[]).length / PER_PAGE);
  paginaActual[modulo] = Math.max(1, Math.min(pagina, pages));
  const renders = {
    clientes:       () => renderTablaClientes(datosModulo[modulo]),
    vehiculos:      () => renderTablaVehiculos(datosModulo[modulo]),
    vacHistorial:   () => renderTablaVacHistorial(vacHistorialData),
    inventario:     () => renderTablaInventario(datosModulo[modulo]),
    compras:        () => renderTablaCompras(datosModulo[modulo]),
    proveedores:    () => renderTablaProveedores(datosModulo[modulo]),
    ordenes:        () => renderTablaOrdenes(datosModulo[modulo]),
    solicitudes:    () => renderTablaSolicitudes(datosModulo[modulo]),
    cotizaciones:   () => renderTablaCotizaciones(datosModulo[modulo]),
    facturacion:    () => renderTablaFacturas(datosModulo[modulo]),
    pagos:          () => renderTablaPagos(datosModulo[modulo]),
    cxc:            () => renderTablaCxC(datosModulo[modulo]),
    empleados:      () => renderTablaEmpleados(datosModulo[modulo]),
    planillas_list: () => renderTablaPlanillas(datosModulo[modulo]),
    gastos:         () => renderTablaGastos(datosModulo[modulo]),
    recibos:        () => renderTablaRecibos(datosModulo[modulo]),
    asistencia:     () => renderTablaAsistencia(datosModulo[modulo]),
    movimientos:    () => renderTablaMovimientos(datosModulo[modulo]),
    reporte:        () => renderReporte({ data: datosModulo[modulo] }),
  };
  if (renders[modulo]) renders[modulo]();
}

// ── PRECIO VENTA AUTO ────────────────────────────────────────
function calcPrecioVenta() {
  const compra = parseFloat(document.getElementById('mPrecioC').value || 0);
  if (compra > 0) {
    const venta = (compra * 1.35).toFixed(2);
    document.getElementById('mPrecioV').value = venta;
  } else {
    document.getElementById('mPrecioV').value = '';
  }
}

// ── RENDER CHECKBOXES TÉCNICOS ───────────────────────────────
function renderCheckboxesTecnicos(wrap, seleccionados = []) {
  if (!tecnicosCache.length) {
    wrap.innerHTML = '<p style="color:var(--muted);font-size:13px">Sin empleados activos registrados.</p>';
    return;
  }
  // Usar div clickeable para evitar problemas de z-index con label
  const container = document.createElement('div');
  tecnicosCache.forEach(t => {
    const isChecked = seleccionados.includes(t.id_empleado);
    const item = document.createElement('div');
    item.style.cssText = 'display:flex;align-items:center;gap:10px;padding:7px 6px;border-radius:6px;cursor:pointer;font-size:13px;transition:background .1s';
    item.innerHTML = `
      <input type="checkbox" class="chkTecnico" value="${t.id_empleado}"
        ${isChecked ? 'checked' : ''}
        style="width:16px;height:16px;accent-color:var(--accent);cursor:pointer;flex-shrink:0">
      <span>${t.nombre}${t.puesto ? ` <small style="color:var(--muted)">(${t.puesto})</small>` : ''}</span>`;
    // Click en cualquier parte del div marca/desmarca
    item.addEventListener('click', function(e) {
      if (e.target.type !== 'checkbox') {
        const cb = this.querySelector('input[type=checkbox]');
        cb.checked = !cb.checked;
      }
      this.style.background = this.querySelector('input').checked ? 'rgba(232,160,32,.12)' : '';
    });
    if (isChecked) item.style.background = 'rgba(232,160,32,.12)';
    container.appendChild(item);
  });
  wrap.innerHTML = '';
  wrap.appendChild(container);
}

// ── TOAST ────────────────────────────────────────────────────
const toastIcons = { success:'✅', error:'❌', info:'ℹ️', warn:'⚠️' };
function toast(msg, type = 'success', dur = 3500) {
  const el = document.createElement('div');
  el.className = `toast toast-${type}`;
  el.innerHTML = `<span class="toast-icon">${toastIcons[type]}</span><span class="toast-msg">${msg}</span><span class="toast-close">✕</span>`;
  el.addEventListener('click', () => rmToast(el));
  document.getElementById('toast-container').appendChild(el);
  setTimeout(() => rmToast(el), dur);
}
function rmToast(el) { if (el.classList.contains('removing')) return; el.classList.add('removing'); setTimeout(() => el.remove(), 250); }

// ── CONFIRM ──────────────────────────────────────────────────
let confirmRes = null;
document.getElementById('confirmOk').addEventListener('click',     () => { closeConfirm(); if (confirmRes) confirmRes(true);  });
document.getElementById('confirmCancel').addEventListener('click', () => { closeConfirm(); if (confirmRes) confirmRes(false); });
function closeConfirm() { document.getElementById('confirmBg').classList.remove('open'); }
function confirmDialog(msg) { document.getElementById('confirmMsg').textContent = msg; document.getElementById('confirmBg').classList.add('open'); return new Promise(r => { confirmRes = r; }); }

// ── HELPERS ──────────────────────────────────────────────────
function cerrarModal(id) { const el = document.getElementById(id); el.classList.remove('open'); el.classList.remove('sobre-modal'); }
function abrirModal(id)  { document.getElementById(id).classList.add('open'); }
function fmtMoneda(n)    { return 'L. ' + parseFloat(n||0).toLocaleString('es-HN', {minimumFractionDigits:2, maximumFractionDigits:2}); }
function badgeEstado(e) {
  const map = { activo:'badge-green', inactivo:'badge-red', borrador:'badge-gray', en_proceso:'badge-yellow', finalizada:'badge-green', facturada:'badge-blue', anulada:'badge-red', pendiente:'badge-yellow', pagada:'badge-green', aprobada:'badge-green', aprobada_cliente:'badge-green', enviada:'badge-blue', rechazada:'badge-red', pendiente_aprobacion:'badge-orange' };
  return `<span class="badge ${map[e]||'badge-gray'}">${e.replace('_',' ')}</span>`;
}

// ── TIPOS DE VEHÍCULO (catálogo compartido: Vehículos + OT) ───
let tiposVehiculoCache = [];
async function cargarTiposVehiculoCache(forzar = false) {
  if (tiposVehiculoCache.length && !forzar) return;
  try {
    const r = await api('controllers/VehiculosController.php?action=tipos');
    if (r.ok && r.data.data) tiposVehiculoCache = r.data.data;
  } catch(e) { tiposVehiculoCache = []; }
}
function llenarSelectTipoVehiculo(selectEl, valorActual = '') {
  if (!selectEl) return;
  selectEl.innerHTML = '<option value="">— Seleccionar —</option>' +
    tiposVehiculoCache.map(t => `<option value="${t.nombre}" ${t.nombre === valorActual ? 'selected' : ''}>${t.nombre}</option>`).join('');
  // Si el valor guardado no está en el catálogo (dato viejo), agregarlo para no perderlo
  if (valorActual && !tiposVehiculoCache.some(t => t.nombre === valorActual)) {
    selectEl.innerHTML += `<option value="${valorActual}" selected>${valorActual}</option>`;
  }
}




// ── CAI: validar fecha límite y rango antes de facturar ──────
// Devuelve { ok:true } o { ok:false, error:'mensaje claro' }
async function validarCAIParaFacturar() {
  try {
    const r = await api('controllers/FacturacionController.php?action=cai_validar');
    if (r.ok) return { ok: true, cai: r.data.data };
    return { ok: false, error: r.data?.error || 'No se puede facturar: el CAI no es válido.' };
  } catch (e) {
    return { ok: false, error: 'No se pudo verificar el CAI.' };
  }
}
