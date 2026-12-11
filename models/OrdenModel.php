<?php
// ============================================================
//  SOLDYMEG — OrdenModel
//  MULTIEMPRESA: todas las consultas filtran por empresa activa
//  (config/empresa.php). Nunca se lee empresa_id de la petición.
// ============================================================
require_once __DIR__ . '/../config/db.php';

class OrdenModel {

    public static function listar(string $estado = ''): array {
        $where  = "WHERE " . filtroEmpresa('ot');
        $params = [];
        if ($estado) { $where .= " AND ot.estado = ?"; $params[] = $estado; }
        else         { $where .= " AND ot.estado != 'anulada'"; }
        // Sin JOIN a técnicos ni GROUP BY: así ninguna suma se multiplica por el número de técnicos.
        $stmt   = getDB()->prepare("
            SELECT ot.id_orden, ot.numero_orden, ot.fecha_apertura, ot.fecha_cierre,
                   ot.placa, ot.marca, ot.modelo, ot.anio, ot.estado,
                   ot.descripcion_trabajo,
                   cl.nombre AS cliente,
                   u.nombre  AS usuario,
                   (SELECT GROUP_CONCAT(CONCAT(e.nombres, ' ', e.apellidos) ORDER BY e.apellidos SEPARATOR ', ')
                      FROM orden_tecnicos ott
                      JOIN empleados e ON e.id_empleado = ott.empleado_id
                     WHERE ott.orden_id = ot.id_orden) AS tecnicos,
                   (COALESCE((SELECT SUM(dm.subtotal) FROM detalle_orden_materiales dm WHERE dm.orden_id = ot.id_orden), 0)
                  + COALESCE((SELECT SUM(mo.subtotal) FROM detalle_orden_mano_obra mo WHERE mo.orden_id = ot.id_orden), 0)) AS valor
            FROM ordenes_trabajo ot
            JOIN clientes cl  ON cl.id_cliente  = ot.cliente_id
            JOIN usuarios u   ON u.id_usuario   = ot.usuario_id
            $where
            ORDER BY ot.fecha_apertura DESC, ot.id_orden DESC
            LIMIT 300
        ");
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function obtener(int $id): ?array {
        $pdo  = getDB();
        $stmt = $pdo->prepare("
            SELECT ot.*, cl.nombre AS cliente, cl.telefono AS cliente_tel,
                   u.nombre AS usuario
            FROM ordenes_trabajo ot
            JOIN clientes cl ON cl.id_cliente = ot.cliente_id
            JOIN usuarios u  ON u.id_usuario  = ot.usuario_id
            WHERE ot.id_orden = ? AND " . filtroEmpresa('ot') . "
        ");
        $stmt->execute([$id]);
        $ot = $stmt->fetch();
        if (!$ot) return null;

        $s = $pdo->prepare("
            SELECT e.id_empleado, CONCAT(e.nombres, ' ', e.apellidos) AS nombre, e.puesto, e.salario_mensual
            FROM orden_tecnicos ott
            JOIN empleados e ON e.id_empleado = ott.empleado_id
            WHERE ott.orden_id = ? ORDER BY e.apellidos, e.nombres
        ");
        $s->execute([$id]);
        $ot['tecnicos'] = $s->fetchAll();

        $s = $pdo->prepare("
            SELECT d.id_detalle_om, d.material_id, d.cantidad,
                   d.precio_unitario, d.subtotal,
                   COALESCE(m.nombre, d.descripcion)          AS material,
                   COALESCE(m.unidad_medida, d.unidad_medida) AS unidad_medida
            FROM detalle_orden_materiales d
            LEFT JOIN materiales m ON m.id_material = d.material_id
            WHERE d.orden_id = ? AND " . filtroEmpresa('d') . "
        ");
        $s->execute([$id]);
        $ot['materiales'] = $s->fetchAll();

        $s = $pdo->prepare("SELECT * FROM detalle_orden_mano_obra WHERE orden_id = ? AND " . filtroEmpresa());
        $s->execute([$id]);
        $ot['mano_obra'] = $s->fetchAll();

        $s = $pdo->prepare("SELECT id_foto, ruta, nombre_original, fecha_subida FROM orden_fotos WHERE orden_id = ? AND " . filtroEmpresa() . " ORDER BY fecha_subida");
        $s->execute([$id]);
        $ot['fotos'] = $s->fetchAll();

        $ot['total_materiales'] = array_sum(array_column($ot['materiales'], 'subtotal'));
        $ot['total_mano_obra']  = array_sum(array_column($ot['mano_obra'],  'subtotal'));
        $ot['total_general']    = $ot['total_materiales'] + $ot['total_mano_obra'];

        return $ot;
    }

    public static function cambiarEstado(int $id, string $estado): bool {
        $fecha_cierre = in_array($estado, ['finalizada', 'facturada', 'cotizado'])
            ? date('Y-m-d') : null;
        if ($fecha_cierre) {
            return getDB()->prepare(
                "UPDATE ordenes_trabajo SET estado=?, fecha_cierre=? WHERE id_orden=? AND " . filtroEmpresa() . "
            ")->execute([$estado, $fecha_cierre, $id]);
        }
        return getDB()->prepare(
            "UPDATE ordenes_trabajo SET estado=? WHERE id_orden=? AND " . filtroEmpresa() . "
        ")->execute([$estado, $id]);
    }

    public static function tecnicos(): array {
        $stmt = getDB()->prepare(
            "SELECT e.id_empleado,
                    CONCAT(e.nombres, ' ', e.apellidos) AS nombre,
                    e.puesto, e.salario_mensual
             FROM empleados e
             LEFT JOIN departamentos d ON d.id_departamento = e.departamento_id
             WHERE e.estado = 'activo'
               AND " . filtroEmpresa('e') . "
               AND (d.nombre IS NULL OR LOWER(d.nombre) NOT IN ('administración','administracion','motoristas','motorista','operaciones'))
             ORDER BY e.apellidos, e.nombres"
        );
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function agregarFoto(int $orden_id, string $ruta, string $nombreOriginal, int $usuario_id): int {
        $pdo = getDB();
        $pdo->prepare("
            INSERT INTO orden_fotos (empresa_id, orden_id, ruta, nombre_original, usuario_id)
            VALUES (?,?,?,?,?)
        ")->execute([empresaActiva(), $orden_id, $ruta, $nombreOriginal, $usuario_id]);
        return (int)$pdo->lastInsertId();
    }

    public static function obtenerFoto(int $id_foto): ?array {
        $stmt = getDB()->prepare("SELECT * FROM orden_fotos WHERE id_foto = ? AND " . filtroEmpresa());
        $stmt->execute([$id_foto]);
        return $stmt->fetch() ?: null;
    }

    public static function listarFotos(int $orden_id): array {
        $stmt = getDB()->prepare("SELECT id_foto, ruta, nombre_original, fecha_subida FROM orden_fotos WHERE orden_id = ? AND " . filtroEmpresa() . " ORDER BY fecha_subida");
        $stmt->execute([$orden_id]);
        return $stmt->fetchAll();
    }

    public static function eliminarFoto(int $id_foto): bool {
        return (bool) getDB()->prepare("DELETE FROM orden_fotos WHERE id_foto = ? AND " . filtroEmpresa())->execute([$id_foto]);
    }

    public static function quitarMaterial(int $detalle_id): bool {
        return getDB()->prepare(
            "DELETE FROM detalle_orden_materiales WHERE id_detalle_om=? AND " . filtroEmpresa() . "
        ")->execute([$detalle_id]);
    }

    public static function quitarManoObra(int $mo_id): bool {
        return getDB()->prepare(
            "DELETE FROM detalle_orden_mano_obra WHERE id_mano_obra=? AND " . filtroEmpresa() . "
        ")->execute([$mo_id]);
    }

    public static function agregarManoObra(int $orden_id, string $desc, float $dias, float $tarifa, float $subtotal): int {
        $pdo = getDB();
        $pdo->prepare(
            "INSERT INTO detalle_orden_mano_obra (empresa_id, orden_id, descripcion, dias, tarifa_dia, subtotal) VALUES (?,?,?,?,?,?)"
        )->execute([empresaActiva(), $orden_id, $desc, $dias, $tarifa, $subtotal]);
        return (int)$pdo->lastInsertId();
    }
}
