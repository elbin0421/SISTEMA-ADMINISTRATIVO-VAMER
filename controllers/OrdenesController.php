<?php
// ============================================================
//  SOLDYMEG — OrdenesController  (usa OrdenModel + OrdenService)
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../models/OrdenModel.php';
require_once __DIR__ . '/../services/OrdenService.php';
header('Content-Type: application/json');

$sesion = requireAuth();
requirePermiso($sesion['rol_id'], 'ordenes_trabajo', 'puede_ver');

$action = $_GET['action'] ?? 'listar';
$method = $_SERVER['REQUEST_METHOD'];

match(true) {
    $action === 'listar'           && $method === 'GET'  => listar(),
    $action === 'obtener'          && $method === 'GET'  => obtener(),
    $action === 'tecnicos'         && $method === 'GET'  => tecnicos(),
    $action === 'crear'            && $method === 'POST' => crear($sesion),
    $action === 'editar'           && $method === 'POST' => editar($sesion),
    $action === 'cambiar_estado'   && $method === 'POST' => cambiarEstado($sesion),
    $action === 'agregar_material' && $method === 'POST' => agregarMaterial($sesion),
    $action === 'quitar_material'  && $method === 'POST' => quitarMaterial($sesion),
    $action === 'agregar_mo'       && $method === 'POST' => agregarManoObra($sesion),
    $action === 'quitar_mo'        && $method === 'POST' => quitarManoObra($sesion),
    $action === 'fotos'            && $method === 'GET'  => listarFotos(),
    $action === 'subir_foto'       && $method === 'POST' => subirFoto($sesion),
    $action === 'eliminar_foto'    && $method === 'POST' => eliminarFoto($sesion),
    default => responder(400, ['error' => 'Accion no valida'])
};

function listar(): void {
    $estado = $_GET['estado'] ?? '';
    responder(200, ['ok' => true, 'data' => OrdenModel::listar($estado)]);
}

function obtener(): void {
    $id = (int)($_GET['id'] ?? 0);
    $ot = OrdenModel::obtener($id);
    if (!$ot) { responder(404, ['error' => 'Orden no encontrada']); return; }
    responder(200, ['ok' => true, 'data' => $ot]);
}

function tecnicos(): void {
    try {
        responder(200, ['ok' => true, 'data' => OrdenModel::tecnicos()]);
    } catch (Exception $e) {
        responder(200, ['ok' => true, 'data' => []]);
    }
}

function crear(array $sesion): void {
    requirePermiso($sesion['rol_id'], 'ordenes_trabajo', 'puede_crear');
    $d         = json_decode(file_get_contents('php://input'), true) ?? [];
    $clienteId = (int)($d['cliente_id'] ?? 0);
    $desc      = trim($d['descripcion_trabajo'] ?? '');
    if (!$clienteId || !$desc) {
        responder(400, ['error' => 'Cliente y descripcion son requeridos.']); return;
    }
    // El cliente debe existir en la empresa activa
    require_once __DIR__ . '/../models/ClienteModel.php';
    if (!ClienteModel::obtener($clienteId)) {
        responder(404, ['error' => 'Cliente no encontrado.']); return;
    }
    try {
        $pdo = getDB();
        $pdo->prepare("
            INSERT INTO ordenes_trabajo
              (empresa_id, numero_orden, fecha_apertura, cliente_id, usuario_id,
               placa, marca, modelo, anio, color, kilometraje,
               numero_motor, numero_chasis, descripcion_trabajo, estado, observaciones, ot_cliente)
            VALUES (" . empresaActiva() . ",'TEMP',?,?,?,?,?,?,?,?,?,?,?,?,'borrador',?,?)
        ")->execute([
            $d['fecha_apertura']     ?? date('Y-m-d'),
            $clienteId,
            $sesion['usuario_id'],
            trim($d['placa']         ?? ''),
            trim($d['marca']         ?? ''),
            trim($d['modelo']        ?? ''),
            ($d['anio']              ?? null) ?: null,
            trim($d['color']         ?? ''),
            ($d['kilometraje']       ?? null) ?: null,
            trim($d['numero_motor']  ?? ''),
            trim($d['numero_chasis'] ?? ''),
            $desc,
            trim($d['observaciones'] ?? ''),
            trim($d['ot_cliente'] ?? '') ?: null,
        ]);
        $newId    = (int)$pdo->lastInsertId();
        $tecnicos = $d['tecnicos'] ?? [];
        if (!empty($tecnicos)) {
            $st = $pdo->prepare("INSERT IGNORE INTO orden_tecnicos (orden_id, empleado_id) VALUES (?,?)");
            foreach ($tecnicos as $empId) { $st->execute([$newId, (int)$empId]); }
        }
        responder(201, ['ok' => true, 'id' => $newId]);
    } catch (Exception $e) {
        responder(500, ['error' => 'No se pudo crear la OT: ' . $e->getMessage()]);
    }
}

function editar(array $sesion): void {
    requirePermiso($sesion['rol_id'], 'ordenes_trabajo', 'puede_editar');
    $d  = json_decode(file_get_contents('php://input'), true) ?? [];
    $id = (int)($d['id'] ?? 0);
    if (!$id) { responder(400, ['error' => 'ID requerido.']); return; }
    $ot = OrdenModel::obtener($id);
    if (!$ot) { responder(404, ['error' => 'Orden no encontrada']); return; }
    if (in_array($ot['estado'], ['facturada', 'anulada'])) {
        responder(400, ['error' => 'No se puede editar una OT facturada o anulada.']); return;
    }
    // El cliente debe existir en la empresa activa
    $nuevoCliente = (int)($d['cliente_id'] ?? 0);
    if ($nuevoCliente) {
        require_once __DIR__ . '/../models/ClienteModel.php';
        if (!ClienteModel::obtener($nuevoCliente)) {
            responder(404, ['error' => 'Cliente no encontrado']); return;
        }
    }
    try {
        $pdo = getDB();
        $pdo->prepare("
            UPDATE ordenes_trabajo SET
              cliente_id=?, fecha_apertura=?,
              placa=?, marca=?, modelo=?, anio=?, color=?, kilometraje=?,
              numero_motor=?, numero_chasis=?, descripcion_trabajo=?, observaciones=?, ot_cliente=?
            WHERE id_orden=? AND " . filtroEmpresa() . "
        ")->execute([
            (int)($d['cliente_id']       ?? 0),
            $d['fecha_apertura']         ?? date('Y-m-d'),
            trim($d['placa']             ?? ''),
            trim($d['marca']             ?? ''),
            trim($d['modelo']            ?? ''),
            ($d['anio']                  ?? null) ?: null,
            trim($d['color']             ?? ''),
            ($d['kilometraje']           ?? null) ?: null,
            trim($d['numero_motor']      ?? ''),
            trim($d['numero_chasis']     ?? ''),
            trim($d['descripcion_trabajo'] ?? ''),
            trim($d['observaciones']     ?? ''),
            trim($d['ot_cliente']        ?? '') ?: null,
            $id,
        ]);
        // Técnicos: borrar y reinsertar
        $pdo->prepare("DELETE FROM orden_tecnicos WHERE orden_id=?")->execute([$id]);
        $tecnicos = $d['tecnicos'] ?? [];
        if (!empty($tecnicos)) {
            $st = $pdo->prepare("INSERT IGNORE INTO orden_tecnicos (orden_id, empleado_id) VALUES (?,?)");
            foreach ($tecnicos as $empId) { $st->execute([$id, (int)$empId]); }
        }
        responder(200, ['ok' => true]);
    } catch (Exception $e) {
        responder(500, ['error' => 'No se pudo actualizar la OT: ' . $e->getMessage()]);
    }
}

function cambiarEstado(array $sesion): void {
    requirePermiso($sesion['rol_id'], 'ordenes_trabajo', 'puede_editar');
    $d      = json_decode(file_get_contents('php://input'), true) ?? [];
    $id     = (int)($d['id']    ?? 0);
    $estado = trim($d['estado'] ?? '');
    if (!$id || !$estado) { responder(400, ['error' => 'id y estado requeridos.']); return; }
    try {
        $res = OrdenService::cambiarEstado($id, $estado);
        responder(200, ['ok' => true, 'data' => $res]);
    } catch (Exception $e) {
        responder(400, ['error' => $e->getMessage()]);
    }
}

function agregarMaterial(array $sesion): void {
    requirePermiso($sesion['rol_id'], 'ordenes_trabajo', 'puede_editar');
    $d      = json_decode(file_get_contents('php://input'), true) ?? [];
    $ordId  = (int)($d['orden_id']        ?? 0);
    $matId  = (int)($d['material_id']     ?? 0) ?: null;
    $desc   = trim($d['descripcion']      ?? '');
    $um     = trim($d['unidad_medida']    ?? '');
    $cant   = (float)($d['cantidad']      ?? 0);
    $precio = (float)($d['precio_unitario'] ?? 0);
    if (!$ordId || $cant <= 0 || (!$matId && !$desc)) {
        responder(400, ['error' => 'Datos invalidos.']); return;
    }
    // Solo se pueden agregar materiales a una OT de la empresa activa
    $ot = OrdenModel::obtener($ordId);
    if (!$ot) { responder(404, ['error' => 'Orden no encontrada']); return; }
    $pdo = getDB();
    // Materiales de OT son solo una lista: NO descuentan inventario.
    if ($matId) {
        $mat = $pdo->prepare("SELECT nombre, unidad_medida FROM materiales WHERE id_material=? AND " . filtroEmpresa());
        $mat->execute([$matId]);
        $row = $mat->fetch();
        if ($row) {
            $desc = $desc ?: $row['nombre'];
            $um   = $um ?: $row['unidad_medida'];
        } else {
            $matId = null;
        }
    }
    $pdo->prepare("
        INSERT INTO detalle_orden_materiales
          (empresa_id, orden_id, material_id, descripcion, unidad_medida, cantidad, precio_unitario, subtotal)
        VALUES (" . empresaActiva() . ",?,?,?,?,?,?,?)
    ")->execute([$ordId, $matId, $desc, $um ?: 'unidad', $cant, $precio, $cant * $precio]);
    responder(201, ['ok' => true]);
}

function quitarMaterial(array $sesion): void {
    requirePermiso($sesion['rol_id'], 'ordenes_trabajo', 'puede_editar');
    $d  = json_decode(file_get_contents('php://input'), true) ?? [];
    $id = (int)($d['id'] ?? 0);
    if (!$id) { responder(400, ['error' => 'ID requerido.']); return; }
    OrdenModel::quitarMaterial($id);
    responder(200, ['ok' => true]);
}

function agregarManoObra(array $sesion): void {
    requirePermiso($sesion['rol_id'], 'ordenes_trabajo', 'puede_editar');
    $d     = json_decode(file_get_contents('php://input'), true) ?? [];
    $ordId = (int)($d['orden_id']   ?? 0);
    $desc  = trim($d['descripcion'] ?? '');
    $dias  = (float)($d['dias']     ?? 1);
    $tarifa = (float)($d['tarifa_dia'] ?? 0);
    if (!$ordId || !$desc) { responder(400, ['error' => 'Datos incompletos.']); return; }
    // Solo se puede agregar mano de obra a una OT de la empresa activa
    $ot = OrdenModel::obtener($ordId);
    if (!$ot) { responder(404, ['error' => 'Orden no encontrada']); return; }
    $sub = isset($d['subtotal_override']) ? (float)$d['subtotal_override'] : round($dias * $tarifa, 2);
    OrdenModel::agregarManoObra($ordId, $desc, $dias, $tarifa, $sub);
    responder(201, ['ok' => true]);
}

function quitarManoObra(array $sesion): void {
    requirePermiso($sesion['rol_id'], 'ordenes_trabajo', 'puede_editar');
    $d  = json_decode(file_get_contents('php://input'), true) ?? [];
    $id = (int)($d['id'] ?? 0);
    if (!$id) { responder(400, ['error' => 'ID requerido.']); return; }
    OrdenModel::quitarManoObra($id);
    responder(200, ['ok' => true]);
}

function listarFotos(): void {
    $ordenId = (int)($_GET['orden_id'] ?? 0);
    if (!$ordenId) { responder(400, ['error' => 'orden_id requerido.']); return; }
    responder(200, ['ok' => true, 'data' => OrdenModel::listarFotos($ordenId)]);
}

function subirFoto(array $sesion): void {
    requirePermiso($sesion['rol_id'], 'ordenes_trabajo', 'puede_editar');
    $d       = json_decode(file_get_contents('php://input'), true) ?? [];
    $ordenId = (int)($d['orden_id'] ?? 0);
    $base64  = $d['imagen_base64'] ?? '';
    $nombre  = trim($d['nombre_original'] ?? 'archivo');

    if (!$ordenId) { responder(400, ['error' => 'orden_id requerido.']); return; }
    if (!$base64)  { responder(400, ['error' => 'Archivo requerido.']); return; }

    // Solo se pueden subir fotos a una OT de la empresa activa
    $ot = OrdenModel::obtener($ordenId);
    if (!$ot) { responder(404, ['error' => 'Orden no encontrada']); return; }

    if (preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,(.+)$/', $base64, $m)) {
        $ext  = $m[1] === 'jpeg' ? 'jpg' : $m[1];
        $data = base64_decode($m[2]);
    } elseif (preg_match('/^data:application\/pdf;base64,(.+)$/', $base64, $m)) {
        $ext  = 'pdf';
        $data = base64_decode($m[1]);
    } else {
        responder(400, ['error' => 'Formato no válido. Usa imagen (jpg, png, webp) o PDF.']); return;
    }
    if ($data === false) { responder(400, ['error' => 'No se pudo procesar el archivo.']); return; }
    if (strlen($data) > 15 * 1024 * 1024) { responder(400, ['error' => 'El archivo supera el tamaño máximo (15MB).']); return; }

    $dir = __DIR__ . '/../' . empresaUploadPath((int)$ot['empresa_id'], "ordenes/{$ordenId}");
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        responder(500, ['error' => 'No se pudo crear el directorio de subida.']); return;
    }
    $archivo = uniqid('ot_' . $ordenId . '_') . '.' . $ext;
    if (file_put_contents("$dir/$archivo", $data) === false) {
        responder(500, ['error' => 'No se pudo guardar el archivo en el servidor.']); return;
    }

    $rutaRelativa = empresaUploadPath((int)$ot['empresa_id'], "ordenes/{$ordenId}") . $archivo;
    $idFoto = OrdenModel::agregarFoto($ordenId, $rutaRelativa, $nombre, $sesion['usuario_id']);
    responder(201, ['ok' => true, 'foto' => [
        'id_foto' => $idFoto, 'ruta' => $rutaRelativa, 'nombre_original' => $nombre,
    ]]);
}

function eliminarFoto(array $sesion): void {
    requirePermiso($sesion['rol_id'], 'ordenes_trabajo', 'puede_editar');
    $d      = json_decode(file_get_contents('php://input'), true) ?? [];
    $idFoto = (int)($d['id'] ?? 0);
    if (!$idFoto) { responder(400, ['error' => 'ID requerido.']); return; }

    $foto = OrdenModel::obtenerFoto($idFoto);
    if (!$foto) { responder(404, ['error' => 'Foto no encontrada.']); return; }

    $rutaFisica = __DIR__ . '/../' . $foto['ruta'];
    if (is_file($rutaFisica)) @unlink($rutaFisica);
    OrdenModel::eliminarFoto($idFoto);
    responder(200, ['ok' => true]);
}

function responder(int $code, array $data): void {
    http_response_code($code); echo json_encode($data); exit;
}
