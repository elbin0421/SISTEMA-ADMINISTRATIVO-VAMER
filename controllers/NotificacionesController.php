<?php
// ============================================================
//  NotificacionesController — avisos del flujo (campana 🔔)
//   · O.T. finalizadas pendientes de cotizar
//   · Cotizaciones aprobadas por el cliente listas para facturar
//  Se calculan por estado (sin tabla): desaparecen solas al cotizar/facturar.
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';

header('Content-Type: application/json');
$sesion = requireAuth();
$rol    = (int)$sesion['rol_id'];

$ots  = [];
$cots = [];

if (tienePermiso($rol, 'ordenes_trabajo', 'puede_ver') && tienePermiso($rol, 'cotizaciones', 'puede_ver')) {
    $st = getDB()->prepare("
        SELECT ot.id_orden, ot.numero_orden, ot.fecha_cierre, ot.placa, cl.nombre AS cliente
        FROM ordenes_trabajo ot
        JOIN clientes cl ON cl.id_cliente = ot.cliente_id
        WHERE ot.estado = 'finalizada'
          AND ot.cotizacion_origen_id IS NULL
          AND " . filtroEmpresa('ot') . "
        ORDER BY ot.fecha_cierre DESC, ot.id_orden DESC
        LIMIT 50");
    $st->execute();
    $ots = $st->fetchAll();
}

if (tienePermiso($rol, 'cotizaciones', 'puede_ver') && tienePermiso($rol, 'facturacion', 'puede_ver')) {
    $st = getDB()->prepare("
        SELECT cot.id_cotizacion, cot.numero_cotizacion, cot.total, cot.unidad, cl.nombre AS cliente
        FROM cotizaciones cot
        JOIN clientes cl ON cl.id_cliente = cot.cliente_id
        WHERE cot.estado = 'aprobada_cliente'
          AND " . filtroEmpresa('cot') . "
          AND NOT EXISTS (
                SELECT 1 FROM ordenes_trabajo o
                WHERE o.cotizacion_origen_id = cot.id_cotizacion
                  AND o.estado NOT IN ('anulada','finalizada','cotizado','facturada')
                  AND o.empresa_id = cot.empresa_id)
        ORDER BY cot.id_cotizacion DESC
        LIMIT 50");
    $st->execute();
    $cots = $st->fetchAll();
}

echo json_encode(['ok' => true, 'ots_por_cotizar' => $ots, 'cots_por_facturar' => $cots]);
