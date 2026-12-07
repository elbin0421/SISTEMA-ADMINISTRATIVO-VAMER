-- ============================================================
--  MIGRACIÓN MULTIEMPRESA v2 — Datos de la empresa para
--  los encabezados de cotizaciones y facturas
--  Requisito previo: migracion_multiempresa_v1.sql ya aplicada.
--  Correr UNA SOLA VEZ, con la base vamer_admin seleccionada.
--  Es idempotente: si se corre dos veces no duplica nada.
--  Compatible con MySQL (5.7 / 8.0) y MariaDB.
--  En producción: haz respaldo antes, como con la v1.
-- ============================================================

-- ── 1. Completar la tabla empresas ──────────────────────────
-- correo y logo faltaban; nombre_comercial es el nombre que
-- sale en los documentos ("VENTAS AMERICA S. DE R.L" en vez
-- del nombre corto "VAMER" que se usa en el menú).
-- NOTA: no se usa "ADD COLUMN IF NOT EXISTS" porque MySQL no
-- lo acepta (es solo de MariaDB) y daba error 1064 en el
-- hosting. En su lugar, un procedimiento revisa si la columna
-- ya existe antes de agregarla.
DELIMITER $$
DROP PROCEDURE IF EXISTS v2_add_column $$
CREATE PROCEDURE v2_add_column()
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns
                   WHERE table_schema = DATABASE() AND table_name = 'empresas' AND column_name = 'correo') THEN
        ALTER TABLE empresas ADD COLUMN correo VARCHAR(150) NULL AFTER telefono;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns
                   WHERE table_schema = DATABASE() AND table_name = 'empresas' AND column_name = 'logo') THEN
        ALTER TABLE empresas ADD COLUMN logo VARCHAR(255) NULL AFTER correo;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns
                   WHERE table_schema = DATABASE() AND table_name = 'empresas' AND column_name = 'nombre_comercial') THEN
        ALTER TABLE empresas ADD COLUMN nombre_comercial VARCHAR(150) NULL AFTER nombre;
    END IF;
END$$
DELIMITER ;
CALL v2_add_column();
DROP PROCEDURE v2_add_column;

-- Si el usuario de la base no tiene permiso para crear
-- procedimientos, borra el bloque de arriba y corre solo:
--   ALTER TABLE empresas ADD COLUMN correo VARCHAR(150) NULL AFTER telefono;
--   ALTER TABLE empresas ADD COLUMN logo VARCHAR(255) NULL AFTER correo;
--   ALTER TABLE empresas ADD COLUMN nombre_comercial VARCHAR(150) NULL AFTER nombre;

-- ── 2. Datos de VAMER (id 2) ───────────────────────────────
-- Son los datos que hoy están escritos a mano en los PDF de
-- cotización y factura. Solo se rellenan si están vacíos, para
-- no pisar un dato que ya se haya cargado a mano.
-- La dirección correcta es la de la factura: Calpules, a dos
-- cuadras de CA-13 (confirmado por Ultrhon 2026-11-29). Si ya
-- corriste la v2 antes con "Frente a Cemcol", ese dato NO se
-- pisa solo: corrígelo en Administración > Empresa, o corre:
--   UPDATE empresas SET direccion = 'Col. San Sebastián, Calpules, a dos cuadras de CA-13, San Pedro Sula, Cortés' WHERE id_empresa = 2;
UPDATE empresas SET
  nombre_comercial = COALESCE(NULLIF(nombre_comercial, ''), 'VENTAS AMERICA S. DE R.L'),
  rtn              = COALESCE(NULLIF(rtn, ''), '05019026315890'),
  direccion        = COALESCE(NULLIF(direccion, ''), 'Col. San Sebastián, Calpules, a dos cuadras de CA-13, San Pedro Sula, Cortés'),
  telefono         = COALESCE(NULLIF(telefono, ''), '9941-8647 | 9596-9903'),
  correo           = COALESCE(NULLIF(correo, ''), 'vamerhn@gmail.com'),
  logo             = COALESCE(NULLIF(logo, ''), 'assets/img/VAMER.png')
WHERE id_empresa = 2;

-- ── 3. Datos de SOLDYMEG (id 1) ────────────────────────────
-- Nombre comercial = nombre corto hasta que se registre el
-- nombre legal. correo y logo quedan NULL: se cargan desde
-- el módulo Empresa (Administración > Empresa) cuando
-- Ultrhon los tenga. RTN y dirección también se cargan ahí.
UPDATE empresas SET
  nombre_comercial = COALESCE(NULLIF(nombre_comercial, ''), 'SOLDYMEG')
WHERE id_empresa = 1;

-- ── 4. Permiso del módulo Empresa ───────────────────────────
-- Solo el Administrador puede ver y editar los datos de la
-- empresa. Los demás roles no ven el módulo.
INSERT INTO permisos (rol_id, modulo, puede_ver, puede_crear, puede_editar, puede_eliminar)
SELECT r.id_rol, 'empresas',
       CASE WHEN r.id_rol = 1 THEN 1 ELSE 0 END,
       0,
       CASE WHEN r.id_rol = 1 THEN 1 ELSE 0 END,
       0
FROM roles r
WHERE NOT EXISTS (
  SELECT 1 FROM permisos p WHERE p.rol_id = r.id_rol AND p.modulo = 'empresas'
);

-- ── Verificación ─────────────────────────────────────────────
--   SELECT id_empresa, nombre, nombre_comercial, rtn, direccion, telefono, correo, logo FROM empresas;
--   -- VAMER (2) debe tener todos los datos; SOLDYMEG (1) solo nombre_comercial.
--   SELECT rol_id, modulo, puede_ver, puede_editar FROM permisos WHERE modulo = 'empresas';
