<div class="module" id="mod-empresas">
  <div class="card">
    <div class="card-header">
      <h4>🏢 Datos de la Empresa</h4>
      <span style="font-size:12px;color:var(--muted)">Edita los datos de la empresa activa (se cambia con el selector del menú). Estos datos salen en el encabezado de las cotizaciones y facturas.</span>
    </div>
    <div style="padding:16px;max-width:640px">
      <div class="alert alert-error" id="empError" style="display:none"></div>
      <div class="form-group"><label>Nombre corto *</label><input type="text" id="empNombre" maxlength="100"></div>
      <div class="form-group"><label>Nombre comercial (sale en los documentos) *</label><input type="text" id="empNombreComercial" maxlength="150" placeholder="Ej: VENTAS AMERICA S. DE R.L"></div>
      <div class="form-group"><label>RTN</label><input type="text" id="empRtn" maxlength="20"></div>
      <div class="form-group"><label>Dirección</label><input type="text" id="empDireccion" maxlength="255"></div>
      <div class="form-group"><label>Teléfono</label><input type="text" id="empTelefono" maxlength="30"></div>
      <div class="form-group"><label>Correo</label><input type="email" id="empCorreo" maxlength="150"></div>
      <div class="form-group">
        <label>Logo</label>
        <div id="empLogoActual" style="margin-bottom:8px"></div>
        <input type="file" id="empLogoFile" accept="image/png,image/jpeg,image/webp">
        <div style="font-size:11px;color:var(--muted);margin-top:4px">PNG o JPG, máx 3 MB. Si no subes logo, la cotización y la factura salen sin imagen.</div>
      </div>
      <button class="btn btn-primary" id="btnGuardarEmpresa">Guardar</button>
    </div>
  </div>
</div>
