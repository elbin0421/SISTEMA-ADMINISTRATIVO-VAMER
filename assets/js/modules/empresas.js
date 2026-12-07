// ── EMPRESA (Administración > Empresa) ───────────────────────
// Edita SOLO la empresa activa. El servidor valida el permiso
// empresas/puede_editar (solo Administrador, migración v2).
async function cargarEmpresas() {
  const r = await api('controllers/EmpresaController.php?action=obtener');
  const errEl = document.getElementById('empError');
  if (!r.ok) {
    if (errEl) { errEl.textContent = r.data.error || 'No se pudieron cargar los datos de la empresa.'; errEl.style.display = 'block'; }
    return;
  }
  const e = r.data.data || {};
  document.getElementById('empNombre').value = e.nombre || '';
  document.getElementById('empNombreComercial').value = e.nombre_comercial || '';
  document.getElementById('empRtn').value = e.rtn || '';
  document.getElementById('empDireccion').value = e.direccion || '';
  document.getElementById('empTelefono').value = e.telefono || '';
  document.getElementById('empCorreo').value = e.correo || '';
  const logoBox = document.getElementById('empLogoActual');
  if (logoBox) {
    logoBox.innerHTML = e.logo
      ? `<img src="/admin/${e.logo}" alt="Logo" style="height:64px;width:auto;object-fit:contain" onerror="this.style.display='none'">`
      : '<span style="font-size:12px;color:var(--muted)">Sin logo cargado.</span>';
  }
  if (errEl) errEl.style.display = 'none';
}
document.getElementById('btnGuardarEmpresa').addEventListener('click', async () => {
  const errEl = document.getElementById('empError');
  errEl.style.display = 'none';
  const body = {
    nombre: document.getElementById('empNombre').value.trim(),
    nombre_comercial: document.getElementById('empNombreComercial').value.trim(),
    rtn: document.getElementById('empRtn').value.trim(),
    direccion: document.getElementById('empDireccion').value.trim(),
    telefono: document.getElementById('empTelefono').value.trim(),
    correo: document.getElementById('empCorreo').value.trim(),
  };
  if (!body.nombre || !body.nombre_comercial) {
    errEl.textContent = 'El nombre y el nombre comercial son obligatorios.';
    errEl.style.display = 'block';
    return;
  }
  const file = document.getElementById('empLogoFile').files[0];
  if (file) {
    if (file.size > 3 * 1024 * 1024) { errEl.textContent = 'El logo pesa más de 3 MB.'; errEl.style.display = 'block'; return; }
    body.logo_data = await new Promise((res, rej) => {
      const rd = new FileReader();
      rd.onload = () => res(rd.result);
      rd.onerror = rej;
      rd.readAsDataURL(file);
    });
  }
  const r = await api('controllers/EmpresaController.php?action=actualizar', { method: 'POST', body: JSON.stringify(body) });
  if (r.ok) {
    toast('Datos de la empresa guardados.', 'success');
    document.getElementById('empLogoFile').value = '';
    cargarEmpresas();
  } else {
    errEl.textContent = r.data.error || 'Error al guardar.';
    errEl.style.display = 'block';
  }
});
