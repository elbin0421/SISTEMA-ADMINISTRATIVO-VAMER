-- ============================================================
--  MIGRACIÓN MULTIEMPRESA v1 — Producción
--  Una sola base de datos (vamer_admin), empresa en sesión.
--
--  LEER ANTES DE CORRERLA EN PRODUCCIÓN:
--  1) Haz un respaldo completo de la base de datos ANTES.
--  2) Corre este archivo UNA SOLA VEZ, con la base vamer_admin
--     seleccionada (phpMyAdmin > Importar, o mysql CLI).
--  3) Es IDEMPOTENTE: si ya se corrió (total o parcialmente),
--     volver a correrla no duplica ni borra nada. Cada cambio
--     revisa primero si ya existe. Sirve igual si la v1 vieja
--     ya se aplicó en este servidor.
--  4) Compatible con MySQL (5.7 / 8.0) y MariaDB.
--  5) NO borra datos ni columnas. Todo el historial queda en
--     VAMER (id 2); SOLDYMEG (id 1) empieza vacío en lo comercial.
--     Los empleados conservan la empresa que ya tienen.
--  6) Después de correrla, sube el código nuevo (el ZIP).
-- ============================================================

-- ── 0. Procedimientos auxiliares (se borran al final) ───────
-- MySQL no acepta "ADD COLUMN IF NOT EXISTS" (solo MariaDB),
-- así que cada cambio revisa information_schema antes de hacerlo.
DELIMITER $$
DROP PROCEDURE IF EXISTS mig_add_column $$
CREATE PROCEDURE mig_add_column(p_tabla VARCHAR(64), p_col VARCHAR(64), p_def TEXT)
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns
                   WHERE table_schema = DATABASE() AND table_name = p_tabla AND column_name = p_col) THEN
        SET @sql = CONCAT('ALTER TABLE `', p_tabla, '` ADD COLUMN `', p_col, '` ', p_def);
        PREPARE stmt FROM @sql;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END$$
DROP PROCEDURE IF EXISTS mig_add_index $$
CREATE PROCEDURE mig_add_index(p_tabla VARCHAR(64), p_indice VARCHAR(64), p_cols TEXT, p_unico TINYINT)
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.statistics
                   WHERE table_schema = DATABASE() AND table_name = p_tabla AND index_name = p_indice) THEN
        SET @sql = CONCAT('ALTER TABLE `', p_tabla, '` ADD ', IF(p_unico = 1, 'UNIQUE ', ''), 'INDEX `', p_indice, '` (', p_cols, ')');
        PREPARE stmt FROM @sql;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END$$
DROP PROCEDURE IF EXISTS mig_drop_index $$
CREATE PROCEDURE mig_drop_index(p_tabla VARCHAR(64), p_indice VARCHAR(64))
BEGIN
    IF EXISTS (SELECT 1 FROM information_schema.statistics
               WHERE table_schema = DATABASE() AND table_name = p_tabla AND index_name = p_indice) THEN
        SET @sql = CONCAT('ALTER TABLE `', p_tabla, '` DROP INDEX `', p_indice, '`');
        PREPARE stmt FROM @sql;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END$$
DELIMITER ;

-- ── 1. Tabla usuario_empresas (qué empresas ve cada usuario) ─
CREATE TABLE IF NOT EXISTS `usuario_empresas` (
  `usuario_id` int(10) UNSIGNED NOT NULL,
  `empresa_id` int(10) UNSIGNED NOT NULL,
  PRIMARY KEY (`usuario_id`, `empresa_id`),
  KEY `idx_ue_empresa` (`empresa_id`),
  CONSTRAINT `fk_ue_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id_usuario`) ON DELETE CASCADE,
  CONSTRAINT `fk_ue_empresa` FOREIGN KEY (`empresa_id`) REFERENCES `empresas` (`id_empresa`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Todos los usuarios ven ambas empresas (se ajusta en Usuarios).
INSERT INTO usuario_empresas (usuario_id, empresa_id)
SELECT u.id_usuario, e.id_empresa FROM usuarios u CROSS JOIN empresas e
WHERE NOT EXISTS (
  SELECT 1 FROM usuario_empresas ue WHERE ue.usuario_id = u.id_usuario AND ue.empresa_id = e.id_empresa
);

-- ── 2. Empresa activa en la sesión ───────────────────────────
CALL mig_add_column('sesiones_admin', 'empresa_activa', "int(10) UNSIGNED NULL DEFAULT 2 AFTER `estado`");
UPDATE sesiones_admin SET empresa_activa = 2 WHERE empresa_activa IS NULL;

-- ── 3. Columna empresa_id en las 40 tablas de negocio ────────
CALL mig_add_column('asistencia_registros', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('backup_config', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('backup_historial', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('cai_facturacion', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('carnets', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('catalogo_precios', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('categorias_material', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('clientes', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('compras', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('cotizaciones', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('departamentos', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('detalle_compras', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('detalle_cotizacion', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('detalle_factura', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('detalle_orden_mano_obra', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('detalle_orden_materiales', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('detalle_planilla', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('factura_cotizaciones', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('facturas', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('gastos_dmc', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('gastos_dmc_items', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('marcaciones', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('marcaciones_config', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('materiales', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('movimientos', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('movimientos_inventario', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('orden_fotos', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('orden_tecnicos', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('ordenes_trabajo', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('pagos_clientes', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('proveedores', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('recibos', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('recibos_detalle', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('recibos_serie', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('requisicion_detalle', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('requisiciones_materiales', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('solicitudes', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('tipos_vehiculo', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('vacaciones', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");
CALL mig_add_column('vehiculos', 'empresa_id', "int(10) UNSIGNED NULL DEFAULT NULL");

-- Índices por empresa (para que el filtro sea rápido).
CALL mig_add_index('asistencia_registros', 'idx_ar_empresa', 'empresa_id', 0);
CALL mig_add_index('backup_config', 'idx_bc_empresa', 'empresa_id', 0);
CALL mig_add_index('backup_historial', 'idx_bh_empresa', 'empresa_id', 0);
CALL mig_add_index('cai_facturacion', 'idx_cai_empresa', 'empresa_id', 0);
CALL mig_add_index('carnets', 'idx_car_empresa', 'empresa_id', 0);
CALL mig_add_index('catalogo_precios', 'idx_cp_empresa', 'empresa_id', 0);
CALL mig_add_index('categorias_material', 'idx_cm_empresa', 'empresa_id', 0);
CALL mig_add_index('clientes', 'idx_cli_empresa', 'empresa_id', 0);
CALL mig_add_index('compras', 'idx_com_empresa', 'empresa_id', 0);
CALL mig_add_index('cotizaciones', 'idx_cot_empresa', 'empresa_id', 0);
CALL mig_add_index('departamentos', 'idx_dep_empresa', 'empresa_id', 0);
CALL mig_add_index('detalle_compras', 'idx_dc_empresa', 'empresa_id', 0);
CALL mig_add_index('detalle_cotizacion', 'idx_dct_empresa', 'empresa_id', 0);
CALL mig_add_index('detalle_factura', 'idx_df_empresa', 'empresa_id', 0);
CALL mig_add_index('detalle_orden_mano_obra', 'idx_dmo_empresa', 'empresa_id', 0);
CALL mig_add_index('detalle_orden_materiales', 'idx_dom_empresa', 'empresa_id', 0);
CALL mig_add_index('detalle_planilla', 'idx_dp_empresa', 'empresa_id', 0);
CALL mig_add_index('factura_cotizaciones', 'idx_fc_empresa', 'empresa_id', 0);
CALL mig_add_index('facturas', 'idx_fac_empresa', 'empresa_id', 0);
CALL mig_add_index('gastos_dmc', 'idx_gas_empresa', 'empresa_id', 0);
CALL mig_add_index('gastos_dmc_items', 'idx_gi_empresa', 'empresa_id', 0);
CALL mig_add_index('marcaciones', 'idx_mar_empresa', 'empresa_id', 0);
CALL mig_add_index('marcaciones_config', 'idx_mc_empresa', 'empresa_id', 0);
CALL mig_add_index('materiales', 'idx_mat_empresa', 'empresa_id', 0);
CALL mig_add_index('movimientos', 'idx_mov_empresa', 'empresa_id', 0);
CALL mig_add_index('movimientos_inventario', 'idx_mi_empresa', 'empresa_id', 0);
CALL mig_add_index('orden_fotos', 'idx_of_empresa', 'empresa_id', 0);
CALL mig_add_index('orden_tecnicos', 'idx_ot_empresa', 'empresa_id', 0);
CALL mig_add_index('ordenes_trabajo', 'idx_otrab_empresa', 'empresa_id', 0);
CALL mig_add_index('pagos_clientes', 'idx_pc_empresa', 'empresa_id', 0);
CALL mig_add_index('proveedores', 'idx_prov_empresa', 'empresa_id', 0);
CALL mig_add_index('recibos', 'idx_rec_empresa', 'empresa_id', 0);
CALL mig_add_index('recibos_detalle', 'idx_rd_empresa', 'empresa_id', 0);
CALL mig_add_index('recibos_serie', 'idx_rs_empresa', 'empresa_id', 0);
CALL mig_add_index('requisicion_detalle', 'idx_rqd_empresa', 'empresa_id', 0);
CALL mig_add_index('requisiciones_materiales', 'idx_req_empresa', 'empresa_id', 0);
CALL mig_add_index('solicitudes', 'idx_sol_empresa', 'empresa_id', 0);
CALL mig_add_index('tipos_vehiculo', 'idx_tv_empresa', 'empresa_id', 0);
CALL mig_add_index('vacaciones', 'idx_vac_empresa', 'empresa_id', 0);
CALL mig_add_index('vehiculos', 'idx_veh_empresa', 'empresa_id', 0);

-- ── 4. Backfill: todo el historial a VAMER (id 2) ────────────
-- 4a. Tablas padre: directo a VAMER donde esté vacío.
UPDATE clientes SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE cotizaciones SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE facturas SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE ordenes_trabajo SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE movimientos SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE gastos_dmc SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE materiales SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE proveedores SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE compras SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE catalogo_precios SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE categorias_material SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE departamentos SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE tipos_vehiculo SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE recibos SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE recibos_serie SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE requisiciones_materiales SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE solicitudes SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE cai_facturacion SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE backup_config SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE backup_historial SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE marcaciones_config SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE vehiculos v JOIN clientes c ON c.id_cliente = v.cliente_id
   SET v.empresa_id = c.empresa_id WHERE v.empresa_id IS NULL;

-- 4b. Tablas ligadas a RRHH: heredan la empresa del empleado.
UPDATE asistencia_registros a JOIN empleados e ON e.id_empleado = a.empleado_id
   SET a.empresa_id = e.empresa_id WHERE a.empresa_id IS NULL;
UPDATE marcaciones m JOIN empleados e ON e.id_empleado = m.empleado_id
   SET m.empresa_id = e.empresa_id WHERE m.empresa_id IS NULL;
UPDATE vacaciones v JOIN empleados e ON e.id_empleado = v.empleado_id
   SET v.empresa_id = e.empresa_id WHERE v.empresa_id IS NULL;
UPDATE carnets c JOIN empleados e ON e.id_empleado = c.empleado_id
   SET c.empresa_id = e.empresa_id WHERE c.empresa_id IS NULL;

-- 4c. Tablas detalle: heredan la empresa del documento padre.
UPDATE detalle_cotizacion d JOIN cotizaciones c ON c.id_cotizacion = d.cotizacion_id
   SET d.empresa_id = c.empresa_id WHERE d.empresa_id IS NULL;
UPDATE detalle_factura d JOIN facturas f ON f.id_factura = d.factura_id
   SET d.empresa_id = f.empresa_id WHERE d.empresa_id IS NULL;
UPDATE factura_cotizaciones fc JOIN facturas f ON f.id_factura = fc.factura_id
   SET fc.empresa_id = f.empresa_id WHERE fc.empresa_id IS NULL;
UPDATE detalle_compras d JOIN compras c ON c.id_compra = d.compra_id
   SET d.empresa_id = c.empresa_id WHERE d.empresa_id IS NULL;
UPDATE detalle_orden_materiales d JOIN ordenes_trabajo o ON o.id_orden = d.orden_id
   SET d.empresa_id = o.empresa_id WHERE d.empresa_id IS NULL;
UPDATE detalle_orden_mano_obra d JOIN ordenes_trabajo o ON o.id_orden = d.orden_id
   SET d.empresa_id = o.empresa_id WHERE d.empresa_id IS NULL;
UPDATE detalle_planilla d JOIN planillas p ON p.id_planilla = d.planilla_id
   SET d.empresa_id = p.empresa_id WHERE d.empresa_id IS NULL;
UPDATE gastos_dmc_items i JOIN gastos_dmc g ON g.id_gasto = i.gasto_id
   SET i.empresa_id = g.empresa_id WHERE i.empresa_id IS NULL;
UPDATE orden_fotos f JOIN ordenes_trabajo o ON o.id_orden = f.orden_id
   SET f.empresa_id = o.empresa_id WHERE f.empresa_id IS NULL;
UPDATE orden_tecnicos t JOIN ordenes_trabajo o ON o.id_orden = t.orden_id
   SET t.empresa_id = o.empresa_id WHERE t.empresa_id IS NULL;
UPDATE pagos_clientes p JOIN facturas f ON f.id_factura = p.factura_id
   SET p.empresa_id = f.empresa_id WHERE p.empresa_id IS NULL;
UPDATE recibos_detalle d JOIN recibos r ON r.id_recibo = d.recibo_id
   SET d.empresa_id = r.empresa_id WHERE d.empresa_id IS NULL;
UPDATE requisicion_detalle d JOIN requisiciones_materiales r ON r.id_requisicion = d.requisicion_id
   SET d.empresa_id = r.empresa_id WHERE d.empresa_id IS NULL;
UPDATE movimientos_inventario m JOIN compras c ON c.id_compra = m.referencia_id AND m.tipo_referencia = 'compra'
   SET m.empresa_id = c.empresa_id WHERE m.empresa_id IS NULL;

-- 4d. Barrido de seguridad: nada puede quedar sin empresa.
UPDATE asistencia_registros SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE backup_config SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE backup_historial SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE cai_facturacion SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE carnets SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE catalogo_precios SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE categorias_material SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE clientes SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE compras SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE cotizaciones SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE departamentos SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE detalle_compras SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE detalle_cotizacion SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE detalle_factura SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE detalle_orden_mano_obra SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE detalle_orden_materiales SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE detalle_planilla SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE factura_cotizaciones SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE facturas SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE gastos_dmc SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE gastos_dmc_items SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE marcaciones SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE marcaciones_config SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE materiales SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE movimientos SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE movimientos_inventario SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE orden_fotos SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE orden_tecnicos SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE ordenes_trabajo SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE pagos_clientes SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE proveedores SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE recibos SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE recibos_detalle SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE recibos_serie SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE requisicion_detalle SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE requisiciones_materiales SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE solicitudes SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE tipos_vehiculo SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE vacaciones SET empresa_id = 2 WHERE empresa_id IS NULL;
UPDATE vehiculos SET empresa_id = 2 WHERE empresa_id IS NULL;

-- ── 5. Correlativos y códigos únicos POR EMPRESA ─────────────
-- Se quita el único global y se crea único por (empresa_id, …).
-- Se mantienen globales: uk_cai_codigo (el CAI es único en el país)
-- y uq_placa (una placa no se repite entre empresas).
CALL mig_drop_index('cotizaciones', 'uk_cotizacion_numero');
CALL mig_add_index('cotizaciones', 'uk_cot_num_emp', 'empresa_id, numero_cotizacion', 1);
CALL mig_drop_index('facturas', 'uk_factura_numero');
CALL mig_add_index('facturas', 'uk_fac_num_emp', 'empresa_id, numero_factura', 1);
CALL mig_drop_index('ordenes_trabajo', 'uk_orden_numero');
CALL mig_add_index('ordenes_trabajo', 'uk_ot_num_emp', 'empresa_id, numero_orden', 1);
CALL mig_drop_index('materiales', 'uk_material_codigo');
CALL mig_add_index('materiales', 'uk_mat_cod_emp', 'empresa_id, codigo', 1);
CALL mig_drop_index('catalogo_precios', 'uk_codigo');
CALL mig_add_index('catalogo_precios', 'uk_catpre_cod_emp', 'empresa_id, codigo', 1);
CALL mig_drop_index('categorias_material', 'uk_cat_nombre');
CALL mig_add_index('categorias_material', 'uk_catnom_emp', 'empresa_id, nombre', 1);
CALL mig_drop_index('departamentos', 'uk_nombre');
CALL mig_add_index('departamentos', 'uk_dep_nom_emp', 'empresa_id, nombre', 1);
CALL mig_drop_index('tipos_vehiculo', 'uk_tipo_nombre');
CALL mig_add_index('tipos_vehiculo', 'uk_tipveh_nom_emp', 'empresa_id, nombre', 1);
CALL mig_drop_index('recibos', 'uq_recibo_numero');
CALL mig_add_index('recibos', 'uq_rec_num_emp', 'empresa_id, numero', 1);
CALL mig_drop_index('requisiciones_materiales', 'uk_numero');
CALL mig_add_index('requisiciones_materiales', 'uk_req_num_emp', 'empresa_id, numero', 1);
CALL mig_drop_index('solicitudes', 'uk_numero_solicitud');
CALL mig_add_index('solicitudes', 'uk_sol_num_emp', 'empresa_id, numero_solicitud', 1);

-- ── 6. Configuración por empresa (respaldos y marcaciones) ───
-- La fila de SOLDYMEG copia la de VAMER, con su propia carpeta.
INSERT INTO backup_config (id, google_client_id, google_client_secret, google_refresh_token, google_email, drive_folder_nombre, drive_folder_id, subir_auto, retencion_local, empresa_id)
SELECT 2, google_client_id, google_client_secret, google_refresh_token, google_email, 'Respaldos SOLDYMEG', NULL, subir_auto, retencion_local, 1
FROM backup_config WHERE id = 1
AND NOT EXISTS (SELECT 1 FROM backup_config WHERE id = 2);
INSERT INTO marcaciones_config (id, hora_entrada, hora_salida, almuerzo_min, trabaja_sabado, sabado_entrada, sabado_salida, tolerancia_min, empresa_id)
SELECT 2, hora_entrada, hora_salida, almuerzo_min, trabaja_sabado, sabado_entrada, sabado_salida, tolerancia_min, 1
FROM marcaciones_config WHERE id = 1
AND NOT EXISTS (SELECT 1 FROM marcaciones_config WHERE id = 2);

-- ── 7. Triggers por empresa ──────────────────────────────────
-- La serie de OT era global; ahora es por empresa (la primera OT
-- de SOLDYMEG será OT-2026-001). El kardex ya no queda sin empresa.
DROP TRIGGER IF EXISTS trg_numero_orden;
DELIMITER $$
CREATE TRIGGER trg_numero_orden BEFORE INSERT ON ordenes_trabajo FOR EACH ROW BEGIN
  DECLARE v_year CHAR(4);
  DECLARE v_seq INT;
  SET v_year = YEAR(CURDATE());
  SELECT COALESCE(MAX(CAST(SUBSTRING(numero_orden, 9) AS UNSIGNED)), 0) + 1
    INTO v_seq
    FROM ordenes_trabajo
   WHERE numero_orden LIKE CONCAT('OT-', v_year, '-%') COLLATE utf8mb4_unicode_ci
     AND empresa_id = NEW.empresa_id;
  SET NEW.numero_orden = CONCAT('OT-', v_year, '-', LPAD(v_seq, 3, '0'));
END$$
DELIMITER ;
DROP TRIGGER IF EXISTS trg_compra_entrada_inventario;
DELIMITER $$
CREATE TRIGGER trg_compra_entrada_inventario AFTER INSERT ON detalle_compras FOR EACH ROW BEGIN
  UPDATE materiales
     SET stock = stock + NEW.cantidad
   WHERE id_material = NEW.material_id;
  INSERT INTO movimientos_inventario
    (material_id, tipo, cantidad, costo_unitario, tipo_referencia, referencia_id, usuario_id, observaciones, empresa_id)
  SELECT
    NEW.material_id, 'entrada', NEW.cantidad, NEW.precio_unitario,
    'compra', NEW.compra_id, c.usuario_id, CONCAT('Compra #', NEW.compra_id), c.empresa_id
  FROM compras c WHERE c.id_compra = NEW.compra_id;
END$$
DELIMITER ;

-- ── 8. Rutas de archivos por empresa ──────────────────────────
-- Las rutas viejas (assets/uploads/empleados/…) pasan a
-- assets/uploads/<vamer|soldymeg>/… según la empresa de cada fila.
-- Solo se tocan las rutas con el formato viejo, así que correr la
-- migración dos veces no las rompe.
UPDATE empleados SET foto = CONCAT('assets/uploads/', IF(empresa_id = 1, 'soldymeg', 'vamer'), '/empleados/', SUBSTRING(foto, 26))
WHERE foto LIKE 'assets/uploads/empleados/%';
UPDATE orden_fotos f JOIN ordenes_trabajo o ON o.id_orden = f.orden_id
   SET f.ruta = CONCAT('assets/uploads/', IF(o.empresa_id = 1, 'soldymeg', 'vamer'), '/ordenes/', SUBSTRING(f.ruta, 24))
WHERE f.ruta LIKE 'assets/uploads/ordenes/%';
UPDATE carnets_empresa SET logo = CONCAT('assets/uploads/', IF(empresa_id = 1, 'soldymeg', 'vamer'), '/carnets/', SUBSTRING(logo, 24))
WHERE logo LIKE 'assets/uploads/carnets/%';
UPDATE carnets_empresa SET firma = CONCAT('assets/uploads/', IF(empresa_id = 1, 'soldymeg', 'vamer'), '/carnets/', SUBSTRING(firma, 24))
WHERE firma LIKE 'assets/uploads/carnets/%';
UPDATE carnets c JOIN empleados e ON e.id_empleado = c.empleado_id
   SET c.fondo_imagen = CONCAT('assets/uploads/', IF(e.empresa_id = 1, 'soldymeg', 'vamer'), '/carnets/', SUBSTRING(c.fondo_imagen, 24))
WHERE c.fondo_imagen LIKE 'assets/uploads/carnets/%';

-- ── 9. Limpieza de los procedimientos auxiliares ──────────────
DROP PROCEDURE IF EXISTS mig_add_column;
DROP PROCEDURE IF EXISTS mig_add_index;
DROP PROCEDURE IF EXISTS mig_drop_index;

-- ── Verificación (correr aparte, solo lectura) ────────────────
--   SELECT table_name, COUNT(*) FROM information_schema.columns
--    WHERE table_schema = DATABASE() AND column_name = 'empresa_id'
--    GROUP BY table_name;
--   -- Deben ser 43 tablas (40 nuevas + empleados, planillas, carnets_empresa).
--   SELECT COUNT(*) AS nulos FROM (
--     SELECT empresa_id FROM clientes UNION ALL SELECT empresa_id FROM facturas
--     UNION ALL SELECT empresa_id FROM cotizaciones UNION ALL SELECT empresa_id FROM ordenes_trabajo
--   ) t WHERE empresa_id IS NULL;
--   -- Debe ser 0.
--   SELECT COUNT(*) FROM usuario_empresas; -- 9 usuarios x 2 empresas = 18.
--   SELECT id_empresa, COUNT(*) FROM empleados GROUP BY empresa_id;
