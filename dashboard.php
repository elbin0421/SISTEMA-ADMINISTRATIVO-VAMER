<?php
require_once __DIR__ . '/config/auth.php';
$sesion = requireAuth();

// Permisos de visibilidad del menú lateral (rol_id -> módulo -> puede_ver)
$stmtPerm = getDB()->prepare("SELECT modulo, puede_ver FROM permisos WHERE rol_id = ?");
$stmtPerm->execute([$sesion['rol_id']]);
$permisosVer = [];
foreach ($stmtPerm->fetchAll() as $p) { $permisosVer[$p['modulo']] = (bool)$p['puede_ver']; }

// Mapa: data-module del menú -> nombre real del módulo en la tabla `permisos`.
// Los módulos que NO aparecen aquí no tienen permiso definido en el sistema
// todavía, así que se muestran siempre (no hay nada que restringir).
$moduloPermiso = [
    'usuarios'      => 'usuarios',
    'roles'         => 'roles',
    'backups'       => 'backups',
    'clientes'      => 'clientes',
    'vehiculos'     => 'vehiculos',
    'inventario'    => 'inventario',
    'requisiciones' => 'requisiciones',
    'compras'       => 'compras',
    'proveedores'   => 'proveedores',
    'solicitudes'   => 'solicitudes',
    'ordenes'       => 'ordenes_trabajo',
    'cotizaciones'  => 'cotizaciones',
    'movimientos'   => 'movimientos',
    'catalogo'      => 'catalogo',
    'facturacion'   => 'facturacion',
    'cai'           => 'cai',
    'libro_ventas'  => 'libro_ventas',
    'pagos'         => 'pagos',
    'gastos'        => 'gastos',
    'planillas'     => 'planillas',
    'carnets'       => 'carnets',
    'vacaciones'    => 'vacaciones',
    'recibos'       => 'recibos',
    'asistencia'    => 'asistencia',
    'marcaciones'   => 'marcaciones',
    'reportes'      => 'reportes',
    'empresas'      => 'empresas',
];

// true si el módulo debe mostrarse: sin permiso definido = visible por defecto;
// con permiso definido = solo si puede_ver está activo.
function puedeVerModulo(string $dataModule) {
    global $moduloPermiso, $permisosVer;
    if (!isset($moduloPermiso[$dataModule])) return true;
    $mod = $moduloPermiso[$dataModule];
    return $permisosVer[$mod] ?? false;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="theme-color" content="#0d1117">
  <link rel="manifest" href="/admin/manifest.webmanifest">
  <link rel="apple-touch-icon" href="/admin/assets/img/icons/icon-192.png">
  <title><?= (defined('ENTORNO') && ENTORNO === 'pruebas') ? '[PRUEBAS] ' : '' ?><?= htmlspecialchars($sesion['empresa_nombre'] ?? 'VAMER') ?> — Dashboard</title>
  <link rel="stylesheet" href="assets/css/dashboard.css">
  <link rel="icon" type="image" href="assets/img/VAMER1.png">
  <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
</head>
<body>
<?php if (defined('ENTORNO') && ENTORNO === 'pruebas'): ?>
<div style="position:fixed;top:0;left:0;right:0;z-index:99999;background:#c62828;color:#fff;text-align:center;font:700 12px Arial,sans-serif;padding:3px 0;letter-spacing:.5px;pointer-events:none">
  ⚠️ AMBIENTE DE PRUEBAS — los datos NO son de producción
</div>
<style>body{padding-top:22px}</style>
<?php endif; ?>
<div id="overlay"></div>

<!-- SIDEBAR -->
<nav id="sidebar">

  <!-- Cabecera: logo + botón hamburguesa -->
  <div class="sidebar-logo">
    <div style="display:flex;align-items:center;gap:10px">
      <?php $empresaNombre = $sesion['empresa_nombre'] ?? 'VAMER'; $empresaSub = $empresaNombre === 'SOLDYMEG' ? 'SOLDYMEG' : 'Ventas America S. de R.L'; ?>
      <div class="vamer-hex"><?= htmlspecialchars(substr($empresaNombre, 0, 1)) ?></div>
      <div class="sb-logo-text"><h2><?= htmlspecialchars($empresaNombre) ?></h2><p><?= htmlspecialchars($empresaSub) ?></p></div>
    </div>
    <button id="btnMenuToggle" title="Colapsar menú">
      <div class="hbr"><span></span><span></span><span></span></div>
    </button>
  </div>

  <!-- Selector de empresa activa: cambia sin cerrar sesión (AuthController cambiar_empresa) -->
  <div class="sb-logo-text" style="padding:10px 12px 4px">
    <select id="selEmpresa" title="Empresa activa" style="width:100%;padding:7px 8px;background:var(--surface);border:1px solid var(--border);border-radius:6px;color:var(--text);font-size:13px;font-weight:600">
      <?php foreach (($sesion['empresas_permitidas'] ?? [EMPRESA_VAMER]) as $eid): ?>
        <option value="<?= (int)$eid ?>" <?= (int)$eid === (int)($sesion['empresa_activa'] ?? EMPRESA_VAMER) ? 'selected' : '' ?>><?= htmlspecialchars(empresaNombre((int)$eid)) ?></option>
      <?php endforeach; ?>
    </select>
  </div>

  <div class="sidebar-nav">

    <!-- Inicio -->
    <a class="nav-item" data-module="inicio" title="Inicio">
      <span class="nav-icon">🏠</span><span class="nav-text">Inicio</span>
    </a>

    <!-- ── 1. ADMINISTRACIÓN ── -->
    <?php if (puedeVerModulo('usuarios') || puedeVerModulo('roles') || puedeVerModulo('backups') || puedeVerModulo('empresas')): ?>
    <div class="nav-group" id="grp-admin">
      <div class="nav-group-header" onclick="toggleGrupo('admin')" title="Administración">
        <span class="nav-icon">⚙️</span>
        <span class="nav-text"><span class="grp-dot"></span>Administración</span>
        <svg class="nav-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"/></svg>
      </div>
      <div class="nav-group-body">
        <?php if (puedeVerModulo('usuarios')): ?><a class="nav-item" data-module="usuarios" title="Usuarios"><span class="nav-icon">👥</span><span class="nav-text">Usuarios</span></a><?php endif; ?>
        <?php if (puedeVerModulo('roles')): ?><a class="nav-item" data-module="roles" title="Roles y Permisos"><span class="nav-icon">🔑</span><span class="nav-text">Roles y Permisos</span></a><?php endif; ?>
        <?php if (puedeVerModulo('backups')): ?><a class="nav-item" data-module="backups" title="Respaldos"><span class="nav-icon">💾</span><span class="nav-text">Respaldos</span></a><?php endif; ?>
        <?php if (puedeVerModulo('empresas')): ?><a class="nav-item" data-module="empresas" title="Datos de la Empresa"><span class="nav-icon">🏢</span><span class="nav-text">Empresa</span></a><?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- ── 2. OPERACIONES ── -->
    <?php if (puedeVerModulo('clientes') || puedeVerModulo('vehiculos') || puedeVerModulo('inventario') || puedeVerModulo('requisiciones') || puedeVerModulo('compras') || puedeVerModulo('proveedores') || puedeVerModulo('ordenes') || puedeVerModulo('solicitudes')): ?>
    <div class="nav-group" id="grp-operaciones">
      <div class="nav-group-header" onclick="toggleGrupo('operaciones')" title="Operaciones">
        <span class="nav-icon">🔧</span>
        <span class="nav-text"><span class="grp-dot"></span>Operaciones</span>
        <svg class="nav-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"/></svg>
      </div>
      <div class="nav-group-body">
        <?php if (puedeVerModulo('clientes')): ?><a class="nav-item" data-module="clientes"    title="Clientes"><span class="nav-icon">🧾</span><span class="nav-text">Clientes</span></a><?php endif; ?>
        <?php if (puedeVerModulo('vehiculos')): ?><a class="nav-item" data-module="vehiculos"   title="Vehículos"><span class="nav-icon">🚗</span><span class="nav-text">Vehículos</span></a><?php endif; ?>
        <?php if (puedeVerModulo('inventario')): ?><a class="nav-item" data-module="inventario"    title="Inventario"><span class="nav-icon">📦</span><span class="nav-text">Inventario</span></a><?php endif; ?>
        <?php if (puedeVerModulo('requisiciones')): ?><a class="nav-item" data-module="requisiciones" title="Requisiciones de Materiales"><span class="nav-icon">📋</span><span class="nav-text">Requisiciones</span></a><?php endif; ?>
        <?php if (puedeVerModulo('compras')): ?><a class="nav-item" data-module="compras"     title="Compras"><span class="nav-icon">🛒</span><span class="nav-text">Compras</span></a><?php endif; ?>
        <?php if (puedeVerModulo('proveedores')): ?><a class="nav-item" data-module="proveedores" title="Proveedores"><span class="nav-icon">🏭</span><span class="nav-text">Proveedores</span></a><?php endif; ?>
        <?php if (puedeVerModulo('solicitudes')): ?><a class="nav-item" data-module="solicitudes" title="Solicitudes"><span class="nav-icon">📝</span><span class="nav-text">Solicitudes</span></a><?php endif; ?>
        <?php if (puedeVerModulo('ordenes')): ?><a class="nav-item" data-module="ordenes"     title="Órdenes de Trabajo"><span class="nav-icon">🔩</span><span class="nav-text">Órdenes de Trabajo</span></a><?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- ── 3. COMERCIAL ── -->
    <?php if (puedeVerModulo('cotizaciones') || puedeVerModulo('movimientos') || puedeVerModulo('catalogo') || puedeVerModulo('facturacion') || puedeVerModulo('cai') || puedeVerModulo('libro_ventas') || puedeVerModulo('pagos') || puedeVerModulo('gastos')): ?>
    <div class="nav-group" id="grp-comercial">
      <div class="nav-group-header" onclick="toggleGrupo('comercial')" title="Comercial">
        <span class="nav-icon">💰</span>
        <span class="nav-text"><span class="grp-dot"></span>Comercial</span>
        <svg class="nav-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"/></svg>
      </div>
      <div class="nav-group-body">
        <?php if (puedeVerModulo('cotizaciones')): ?><a class="nav-item" data-module="cotizaciones"  title="Cotizaciones"><span class="nav-icon">📑</span><span class="nav-text">Cotizaciones</span></a><?php endif; ?>
        <?php if (puedeVerModulo('movimientos')): ?><a class="nav-item" data-module="movimientos"   title="Movimientos"><span class="nav-icon">🚛</span><span class="nav-text">Movimientos</span></a><?php endif; ?>
        <?php if (puedeVerModulo('catalogo')): ?><a class="nav-item" data-module="catalogo"      title="Catálogo de Precios"><span class="nav-icon">📂</span><span class="nav-text">Catálogo de Precios</span></a><?php endif; ?>
        <?php if (puedeVerModulo('facturacion')): ?><a class="nav-item" data-module="facturacion"   title="Facturación"><span class="nav-icon">💳</span><span class="nav-text">Facturación</span></a><?php endif; ?>
        <?php if (puedeVerModulo('cai')): ?><a class="nav-item" data-module="cai"           title="CAI"><span class="nav-icon">🏷️</span><span class="nav-text">CAI</span></a><?php endif; ?>
        <?php if (puedeVerModulo('libro_ventas')): ?><a class="nav-item" data-module="libro_ventas"  title="Libro de Ventas"><span class="nav-icon">📒</span><span class="nav-text">Libro de Ventas</span></a><?php endif; ?>
        <?php if (puedeVerModulo('pagos')): ?><a class="nav-item" data-module="pagos"         title="Pagos"><span class="nav-icon">💵</span><span class="nav-text">Pagos</span></a><?php endif; ?>
        <?php if (puedeVerModulo('gastos')): ?><a class="nav-item" data-module="gastos"        title="Gastos DMC"><span class="nav-icon">🧾</span><span class="nav-text">Gastos DMC</span></a><?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- ── 4. RRHH ── -->
    <?php if (puedeVerModulo('planillas') || puedeVerModulo('vacaciones') || puedeVerModulo('recibos') || puedeVerModulo('asistencia') || puedeVerModulo('marcaciones') || puedeVerModulo('carnets')): ?>
    <div class="nav-group" id="grp-rrhh">
      <div class="nav-group-header" onclick="toggleGrupo('rrhh')" title="RRHH">
        <span class="nav-icon">👷</span>
        <span class="nav-text"><span class="grp-dot"></span>RRHH</span>
        <svg class="nav-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"/></svg>
      </div>
      <div class="nav-group-body">
        <?php if (puedeVerModulo('planillas')): ?>
        <a class="nav-item" data-module="planillas" data-tab="empleados" title="Empleados"><span class="nav-icon">👷</span><span class="nav-text">Empleados</span></a>
        <a class="nav-item" data-module="planillas" data-tab="planillas" title="Planillas"><span class="nav-icon">📋</span><span class="nav-text">Planillas</span></a>
        <a class="nav-item" data-module="planillas" data-tab="resumen" title="Resumen Mensual"><span class="nav-icon">📊</span><span class="nav-text">Resumen Mensual</span></a>
        <a class="nav-item" data-module="planillas" data-tab="especiales" title="14vo y Aguinaldo"><span class="nav-icon">🎄</span><span class="nav-text">14vo &amp; Aguinaldo</span></a>
        <?php endif; ?>
        <?php if (puedeVerModulo('vacaciones')): ?><a class="nav-item" data-module="vacaciones" title="Vacaciones"><span class="nav-icon">🏖️</span><span class="nav-text">Vacaciones</span></a><?php endif; ?>
        <?php if (puedeVerModulo('recibos')): ?><a class="nav-item" data-module="recibos" title="Recibos"><span class="nav-icon">🧾</span><span class="nav-text">Recibos</span></a><?php endif; ?>
        <?php if (puedeVerModulo('asistencia')): ?><a class="nav-item" data-module="asistencia" title="Tiempo Extra y Faltas"><span class="nav-icon">🕒</span><span class="nav-text">Tiempo Extra y Faltas</span></a><?php endif; ?>
        <?php if (puedeVerModulo('marcaciones')): ?><a class="nav-item" data-module="marcaciones" title="Asistencia Diaria"><span class="nav-icon">🕘</span><span class="nav-text">Asistencia Diaria</span></a><?php endif; ?>
        <?php if (puedeVerModulo('carnets')): ?><a class="nav-item" data-module="carnets" title="Carnets"><span class="nav-icon">🪪</span><span class="nav-text">Carnets</span></a><?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- ── 5. ANÁLISIS ── -->
    <?php if (puedeVerModulo('reportes')): ?>
    <div class="nav-group" id="grp-analisis">
      <div class="nav-group-header" onclick="toggleGrupo('analisis')" title="Análisis">
        <span class="nav-icon">📊</span>
        <span class="nav-text"><span class="grp-dot"></span>Análisis</span>
        <svg class="nav-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"/></svg>
      </div>
      <div class="nav-group-body">
        <?php
        $menuReportes = [
          'ventas' => ['📈', 'Ventas'], 'cxc' => ['🕐', 'Cuentas x Cobrar'], 'retenciones' => ['📋', 'Retenciones'],
          'rentabilidad' => ['💹', 'Rentabilidad OT'], 'inventario' => ['📦', 'Inventario'], 'movimientos' => ['🚛', 'Movimientos MAERSK / ALPLA'], 'pagos' => ['💵', 'Integración de Pagos'],
        ];
        foreach ($menuReportes as $rk => [$ri, $rl]):
          if (!tienePermiso($sesion['rol_id'], "reportes_$rk", 'puede_ver')) continue; ?>
        <a class="nav-item" data-module="reportes" data-reporte="<?= $rk ?>" title="Reporte: <?= htmlspecialchars($rl) ?>"><span class="nav-icon"><?= $ri ?></span><span class="nav-text"><?= htmlspecialchars($rl) ?></span></a>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

  </div><!-- /sidebar-nav -->

  <div class="sidebar-footer">
    <div class="user-info sb-logo-text">
      <p id="sidebarNombre"><?= htmlspecialchars($sesion['nombre'] ?? '—') ?></p>
      <span id="sidebarRol"><?= htmlspecialchars($sesion['rol'] ?? '—') ?></span>
    </div>
    <button id="btnLogout"><span class="nav-icon">🚪</span><span class="nav-text">Cerrar sesión</span></button>
  </div>

</nav>



<!-- MAIN -->
<div id="main">
  <div class="topbar">
  <div class="topbar-left">
    <button id="btnMenuToggleTop" class="topbar-menu-btn" title="Menú">
      <div class="hbr"><span></span><span></span><span></span></div>
    </button>
    <h3 id="topbarTitle">Inicio</h3>
  </div>

  <!-- Contenedor derecho: agrupa empresa, Solicitudes y la Fecha -->
  <div class="topbar-right" style="display:flex; align-items:center; gap:10px; margin-left:auto;">

    <!-- Selector de empresa en el topbar: solo se ve en móvil (en escritorio está en el sidebar) -->
    <select id="selEmpresaTop" class="topbar-empresa" title="Empresa activa">
      <?php foreach (($sesion['empresas_permitidas'] ?? [EMPRESA_VAMER]) as $eid): ?>
        <option value="<?= (int)$eid ?>" <?= (int)$eid === (int)($sesion['empresa_activa'] ?? EMPRESA_VAMER) ? 'selected' : '' ?>><?= htmlspecialchars(empresaNombre((int)$eid)) ?></option>
      <?php endforeach; ?>
    </select>

    <!-- Notificaciones: solicitudes pendientes -->
    <div id="notifSolWrap" style="display:none; position:relative;">
      <button class="btn btn-secondary" id="notifSolBtn" onclick="toggleNotifSol()" style="position:relative">
        🔔 <span class="notif-txt">Solicitudes</span> <span id="notifSolBadge" class="badge badge-red" style="margin-left:6px;display:none">0</span>
      </button>
      <div id="notifSolPanel" style="display:none;position:absolute;right:0;top:100%;margin-top:6px;z-index:60;width:380px;max-width:92vw;max-height:420px;overflow:auto;background:var(--surface);border:1px solid var(--border);border-radius:10px;box-shadow:0 10px 30px rgba(0,0,0,.4)"></div>
    </div>

    <span class="clock" id="clock"></span>
  </div>
</div>
  <div class="content">
    <?php
    $modulos = [
      'inicio','clientes','vehiculos','inventario','requisiciones','compras','proveedores',
      'solicitudes','ordenes','cotizaciones','movimientos','catalogo','facturacion','cai','libro_ventas',
      'pagos','planillas','vacaciones','recibos','asistencia','marcaciones','carnets','gastos','reportes','usuarios_roles','backups','empresas',
    ];
    foreach ($modulos as $mod) {
      $f = __DIR__ . "/views/modulos/{$mod}.php";
      if (file_exists($f)) include $f;
    }

    $modales = [
      'clientes','vehiculos','inventario','compras_proveedores',
      'solicitudes','ordenes','cotizaciones','movimientos','catalogo_precios','facturacion',
      'pagos','planillas','planillas_especiales','vacaciones','recibos','asistencia','marcaciones','carnets','gastos','usuarios','requisicion',
    ];
    foreach ($modales as $modal) {
      $f = __DIR__ . "/views/modales/{$modal}.php";
      if (file_exists($f)) include $f;
    }
    ?>
  </div>
</div>

<div id="toast-container"></div>
<div id="confirmBg">
  <div id="confirmBox">
    <p id="confirmMsg">¿Estás seguro?</p>
    <div class="confirm-btns">
      <button class="btn btn-secondary" id="confirmCancel">Cancelar</button>
      <button class="btn btn-danger" id="confirmOk">Confirmar</button>
    </div>
  </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<!-- dashboard.js separado en módulos para mantenibilidad — cargar EN ESTE ORDEN -->
<script src="assets/js/modules/core.js"></script>
<script src="assets/js/modules/inicio.js"></script>
<script src="assets/js/modules/clientes.js"></script>
<script src="assets/js/modules/inventario.js"></script>
<script src="assets/js/modules/proveedores.js"></script>
<script src="assets/js/modules/compras.js"></script>
<script src="assets/js/modules/solicitudes.js"></script>
<script src="assets/js/modules/ordenes.js"></script>
<script src="assets/js/modules/usuarios.js"></script>
<script src="assets/js/modules/cotizaciones.js"></script>
<script src="assets/js/modules/facturacion.js"></script>
<script src="assets/js/modules/libro_ventas.js"></script>
<script src="assets/js/modules/cai.js"></script>
<script src="assets/js/modules/pagos.js"></script>
<script src="assets/js/modules/planillas.js"></script>
<script src="assets/js/modules/reportes.js"></script>
<script src="assets/js/modules/facturar_multiple.js"></script>
<script src="assets/js/modules/vehiculos.js"></script>
<script src="assets/js/modules/vacaciones.js"></script>
<script src="assets/js/modules/recibos.js"></script>
<script src="assets/js/modules/asistencia.js"></script>
<script src="assets/js/modules/marcaciones.js"></script>
<script src="assets/js/modules/backups.js"></script>
<script src="assets/js/modules/carnets.js"></script>
<script src="assets/js/modules/movimientos.js"></script>
<script src="assets/js/modules/gastos.js"></script>
<script src="assets/js/modules/catalogo.js"></script>
<script src="assets/js/modules/requisiciones.js"></script>
<script src="assets/js/modules/empresas.js"></script>
</body>
</html>
