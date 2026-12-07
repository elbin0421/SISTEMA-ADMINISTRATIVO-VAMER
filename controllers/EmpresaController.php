<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../models/EmpresaModel.php';
header('Content-Type: application/json');

$sesion = requireAuth();
$action = $_GET['action'] ?? 'listar';

try {
    match($action) {
        'listar'     => listar($sesion),
        'obtener'    => obtener($sesion),
        'actualizar' => actualizar($sesion),
        default      => responder(400, ['error' => 'Accion no valida'])
    };
} catch (Throwable $e) {
    responder(400, ['error' => $e->getMessage()]);
}

/** Selector: solo las empresas permitidas para el usuario. */
function listar(array $sesion): void {
    $todas = EmpresaModel::listar();
    $permitidas = $sesion['empresas_permitidas'] ?? array_keys(empresasDisponibles());
    $data = array_values(array_filter($todas, fn($e) => in_array((int)$e['id_empresa'], $permitidas, true)));
    responder(200, ['ok' => true, 'data' => $data, 'empresa_activa' => $sesion['empresa_activa']]);
}

/** Datos de la empresa activa (para el módulo Empresa). */
function obtener(array $sesion): void {
    $empresa = EmpresaModel::obtener((int)$sesion['empresa_activa']);
    if (!$empresa) responder(404, ['error' => 'Empresa no encontrada']);
    responder(200, ['ok' => true, 'data' => $empresa]);
}

/** Edita SOLO la empresa activa. Requiere permiso empresas/puede_editar. */
function actualizar(array $sesion): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        responder(405, ['error' => 'Metodo no permitido']);
    }
    requirePermiso((int)$sesion['rol_id'], 'empresas', 'puede_editar');
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    $id = (int)$sesion['empresa_activa'];
    if (!empty($data['logo_data'])) {
        $data['logo'] = EmpresaModel::guardarLogo($id, (string)$data['logo_data']);
        unset($data['logo_data']);
    }
    $ok = EmpresaModel::actualizar($id, $data);
    responder(200, ['ok' => $ok, 'data' => EmpresaModel::obtener($id)]);
}

function responder(int $code, array $data): void {
    http_response_code($code);
    echo json_encode($data);
    exit;
}
