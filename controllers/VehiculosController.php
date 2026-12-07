<?php
// ============================================================
//  SOLDYMEG — VehiculosController
//  Gestión de vehículos ligados a clientes
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';
header('Content-Type: application/json');

$sesion = requireAuth();
requirePermiso($sesion['rol_id'], 'vehiculos', 'puede_ver');

$action = $_GET['action'] ?? 'listar';
$method = $_SERVER['REQUEST_METHOD'];

match(true) {
    $action === 'listar'          && $method === 'GET'  => listar(),
    $action === 'tipos'           && $method === 'GET'  => tipos(),
    $action === 'por_cliente'     && $method === 'GET'  => porCliente(),
    $action === 'obtener'         && $method === 'GET'  => obtener(),
    $action === 'por_placa'       && $method === 'GET'  => porPlaca(),
    $action === 'crear'           && $method === 'POST' => crear($sesion),
    $action === 'editar'          && $method === 'POST' => editar($sesion),
    $action === 'eliminar'        && $method === 'POST' => eliminar($sesion),
    $action === 'cambiar_estado'  && $method === 'POST' => cambiarEstado($sesion),
    default => responder(400, ['error' => 'Acción no válida'])
};

function listar(): void {
    // MULTIEMPRESA: solo vehículos de la empresa activa.
    $stmt = getDB()->prepare("
        SELECT v.*, c.nombre AS cliente
        FROM vehiculos v
        JOIN clientes c ON c.id_cliente = v.cliente_id
        WHERE v.estado = 'activo' AND v.empresa_id = ?
        ORDER BY v.placa
    ");
    $stmt->execute([empresaActiva()]);
    responder(200, ['ok' => true, 'data' => $stmt->fetchAll()]);
}

function tipos(): void {
    // MULTIEMPRESA: solo tipos de la empresa activa.
    $stmt = getDB()->prepare("
        SELECT id_tipo, nombre FROM tipos_vehiculo
        WHERE estado = 'activo' AND empresa_id = ?
        ORDER BY id_tipo
    ");
    $stmt->execute([empresaActiva()]);
    responder(200, ['ok' => true, 'data' => $stmt->fetchAll()]);
}

function porCliente(): void {
    $clienteId = (int)($_GET['cliente_id'] ?? 0);
    if (!$clienteId) { responder(400, ['error' => 'cliente_id requerido']); return; }
    // MULTIEMPRESA: el cliente y sus vehículos deben ser de la empresa activa.
    $stmt = getDB()->prepare("
        SELECT v.id_vehiculo, v.placa, v.marca, v.modelo, v.anio, v.color, v.numero_motor, v.numero_chasis
        FROM vehiculos v
        JOIN clientes c ON c.id_cliente = v.cliente_id
        WHERE v.cliente_id = ? AND v.estado = 'activo' AND v.empresa_id = ? AND c.empresa_id = ?
        ORDER BY v.placa
    ");
    $stmt->execute([$clienteId, empresaActiva(), empresaActiva()]);
    responder(200, ['ok' => true, 'data' => $stmt->fetchAll()]);
}

function obtener(): void {
    $id = (int)($_GET['id'] ?? 0);
    $stmt = getDB()->prepare("SELECT * FROM vehiculos WHERE id_vehiculo = ? AND empresa_id = ?");
    $stmt->execute([$id, empresaActiva()]);
    $row = $stmt->fetch();
    if (!$row) { responder(404, ['error' => 'Vehículo no encontrado']); return; }
    responder(200, ['ok' => true, 'data' => $row]);
}

function porPlaca(): void {
    $placa = trim($_GET['placa'] ?? '');
    if (!$placa) { responder(400, ['error' => 'placa requerida']); return; }
    // MULTIEMPRESA: solo un vehículo de la empresa activa (la placa es única global).
    $stmt = getDB()->prepare("
        SELECT v.*, c.nombre AS cliente
        FROM vehiculos v
        JOIN clientes c ON c.id_cliente = v.cliente_id
        WHERE v.placa = ? AND v.empresa_id = ?
        LIMIT 1
    ");
    $stmt->execute([$placa, empresaActiva()]);
    $row = $stmt->fetch();
    if (!$row) { responder(404, ['error' => 'Placa no encontrada']); return; }
    responder(200, ['ok' => true, 'data' => $row]);
}

function crear(array $sesion): void {
    $d         = json_decode(file_get_contents('php://input'), true) ?? [];
    $clienteId = (int)($d['cliente_id'] ?? 0);
    $placa     = trim($d['placa'] ?? '');
    if (!$clienteId || !$placa) {
        responder(400, ['error' => 'cliente_id y placa son requeridos.']); return;
    }
    $pdo = getDB();
    // MULTIEMPRESA: el cliente debe ser de la empresa activa.
    $chkCli = $pdo->prepare("SELECT 1 FROM clientes WHERE id_cliente=? AND empresa_id=?");
    $chkCli->execute([$clienteId, empresaActiva()]);
    if (!$chkCli->fetch()) { responder(400, ['error' => 'Cliente no encontrado.']); return; }
    // Verificar placa única
    $ex = $pdo->prepare("SELECT id_vehiculo FROM vehiculos WHERE placa = ?");
    $ex->execute([$placa]);
    if ($ex->fetch()) { responder(409, ['error' => 'La placa ya está registrada.']); return; }

    $pdo->prepare("
        INSERT INTO vehiculos (empresa_id, cliente_id, placa, marca, modelo, anio, color, numero_motor, numero_chasis, observaciones)
        VALUES (?,?,?,?,?,?,?,?,?,?)
    ")->execute([
        empresaActiva(),
        $clienteId,
        strtoupper($placa),
        trim($d['marca']           ?? ''),
        trim($d['modelo']          ?? ''),
        ($d['anio']                ?? null) ?: null,
        trim($d['color']           ?? ''),
        trim($d['numero_motor']    ?? ''),
        trim($d['numero_chasis']   ?? ''),
        trim($d['observaciones']   ?? ''),
    ]);
    responder(201, ['ok' => true, 'id' => (int)$pdo->lastInsertId()]);
}

function editar(array $sesion): void {
    $d  = json_decode(file_get_contents('php://input'), true) ?? [];
    $id = (int)($d['id'] ?? 0);
    if (!$id) { responder(400, ['error' => 'ID requerido.']); return; }
    // MULTIEMPRESA: el vehículo y el cliente nuevo deben ser de la empresa activa.
    $chkCli = getDB()->prepare("SELECT 1 FROM clientes WHERE id_cliente=? AND empresa_id=?");
    $chkCli->execute([(int)($d['cliente_id'] ?? 0), empresaActiva()]);
    if (!$chkCli->fetch()) { responder(400, ['error' => 'Cliente no encontrado.']); return; }
    getDB()->prepare("
        UPDATE vehiculos SET
          cliente_id=?, placa=?, marca=?, modelo=?, anio=?, color=?,
          numero_motor=?, numero_chasis=?, observaciones=?
        WHERE id_vehiculo=? AND empresa_id=?
    ")->execute([
        (int)($d['cliente_id']      ?? 0),
        strtoupper(trim($d['placa'] ?? '')),
        trim($d['marca']            ?? ''),
        trim($d['modelo']           ?? ''),
        ($d['anio']                 ?? null) ?: null,
        trim($d['color']            ?? ''),
        trim($d['numero_motor']     ?? ''),
        trim($d['numero_chasis']    ?? ''),
        trim($d['observaciones']    ?? ''),
        $id, empresaActiva(),
    ]);
    responder(200, ['ok' => true]);
}

function eliminar(array $sesion): void {
    $d  = json_decode(file_get_contents('php://input'), true) ?? [];
    $id = (int)($d['id'] ?? 0);
    if (!$id) { responder(400, ['error' => 'ID requerido.']); return; }
    // MULTIEMPRESA: solo un vehículo de la empresa activa.
    getDB()->prepare("UPDATE vehiculos SET estado='inactivo' WHERE id_vehiculo=? AND empresa_id=?")->execute([$id, empresaActiva()]);
    responder(200, ['ok' => true]);
}

function cambiarEstado(array $sesion): void {
    $d      = json_decode(file_get_contents('php://input'), true) ?? [];
    $id     = (int)($d['id']     ?? 0);
    $estado = trim($d['estado']  ?? '');
    if (!$id || !in_array($estado, ['activo','inactivo'])) {
        responder(400, ['error' => 'Datos inválidos.']); return;
    }
    // MULTIEMPRESA: solo un vehículo de la empresa activa.
    getDB()->prepare("UPDATE vehiculos SET estado=? WHERE id_vehiculo=? AND empresa_id=?")->execute([$estado, $id, empresaActiva()]);
    responder(200, ['ok' => true]);
}

function responder(int $code, array $data): void {
    http_response_code($code); echo json_encode($data); exit;
}
