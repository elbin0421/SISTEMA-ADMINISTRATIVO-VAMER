<div class="module active" id="mod-inicio">

  <!-- Notificaciones: solicitudes pendientes -->
  <!--<div id="notifSolWrap" style="display:none;position:relative;display:none;justify-content:flex-end;margin-bottom:12px">
    <button class="btn btn-secondary" id="notifSolBtn" onclick="toggleNotifSol()" style="position:relative">
      🔔 Solicitudes <span id="notifSolBadge" class="badge badge-red" style="margin-left:6px;display:none">0</span>
    </button>
    <div id="notifSolPanel" style="display:none;position:absolute;right:0;top:100%;margin-top:6px;z-index:60;width:380px;max-width:92vw;max-height:420px;overflow:auto;background:var(--surface);border:1px solid var(--border);border-radius:10px;box-shadow:0 10px 30px rgba(0,0,0,.4)"></div>
  </div>-->

  <!-- KPIs -->
  <div class="kpi-grid" style="grid-template-columns:repeat(auto-fit,minmax(175px,1fr));gap:14px;margin-bottom:20px">
    <div class="kpi-card" style="border-left:4px solid var(--accent)">
      <div class="kpi-label">💰 Ventas del día</div>
      <div class="kpi-val" id="kpiVentasDia">—</div>
      <div class="kpi-sub" id="kpiVentasDiaCant">— facturas</div>
    </div>
    <div class="kpi-card" style="border-left:4px solid #e07b39">
      <div class="kpi-label">🕐 Cuentas por cobrar</div>
      <div class="kpi-val" id="kpiCxC" style="color:#e07b39">—</div>
      <div class="kpi-sub" id="kpiCxCCant">— facturas pendientes</div>
    </div>
    <div class="kpi-card" style="border-left:4px solid #9b59b6">
      <div class="kpi-label">📋 Cotizaciones pendientes de factura</div>
      <div class="kpi-val" id="kpiOCPend" style="color:#9b59b6">—</div>
      <div class="kpi-sub" id="kpiOCPendCant">— sin facturar</div>
    </div>
    <div class="kpi-card" style="border-left:4px solid #3ea8e0">
      <div class="kpi-label">🚛 Movimientos pendientes de facturar</div>
      <div class="kpi-val" id="kpiOTProceso" style="color:#3ea8e0">—</div>
      <div class="kpi-sub">movimientos sin factura</div>
    </div>
    <div class="kpi-card" style="border-left:4px solid #c94040">
      <div class="kpi-label">📦 Stock bajo mínimo</div>
      <div class="kpi-val stock-bajo" id="kpiStockBajo">—</div>
      <div class="kpi-sub">materiales críticos</div>
    </div>
  </div>

  <!-- Gráfico + Cotizaciones -->
  <div style="display:grid;grid-template-columns:1fr 370px;gap:16px;margin-bottom:16px" id="inicioFila2">
    <div class="card" style="margin-bottom:0;display:flex;flex-direction:column">
      <div class="card-header">
        <h4>📈 Ingresos mensuales</h4>
        <span style="font-size:12px;color:var(--muted)">Últimos 6 meses</span>
      </div>
      <div style="position:relative;flex:1;min-height:320px;width:100%">
        <canvas id="graficoIngresos" style="position:absolute;inset:0;width:100%!important;height:100%!important"></canvas>
        <div id="graficoLoading" style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;color:var(--muted);font-size:13px">Cargando...</div>
      </div>
    </div>
    <div class="card" style="margin-bottom:0">
      <div class="card-header">
        <h4>📑 Últimas cotizaciones</h4>
        <button class="btn btn-sm btn-secondary" onclick="navegarModulo('cotizaciones')">Ver todas</button>
      </div>
      <div id="inicioCotizaciones"><p class="loading">Cargando...</p></div>
    </div>
  </div>

  <!-- OT Recientes -->
  <div class="card">
    <div class="card-header">
      <h4>🔧 Órdenes de Trabajo recientes</h4>
      <button class="btn btn-sm btn-secondary" onclick="navegarModulo('ordenes')">Ver todas</button>
    </div>
    <div class="table-wrap" id="otRecientes"><p class="loading">Cargando...</p></div>
  </div>

  <!-- Footer -->
  <?php require_once __DIR__ . '/../../config/version.php'; ?>
  <footer style="margin-top:24px;padding:14px 0 4px;border-top:1px solid var(--border);display:flex;flex-wrap:wrap;justify-content:space-between;gap:6px 16px;font-size:12px;color:var(--muted)">
    <span>© <?= date('Y') ?> Ventas América S. de R.L. Todos los derechos reservados.</span>
    <span>Sistema Administrativo <?= htmlspecialchars($sesion['empresa_nombre'] ?? 'VAMER') ?> · Versión <?= htmlspecialchars(SISTEMA_VERSION) ?></span>
  </footer>

</div>
