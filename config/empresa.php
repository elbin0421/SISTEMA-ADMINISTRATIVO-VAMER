<?php
// ============================================================
//  MULTIEMPRESA — Empresa activa en sesión (una sola base)
//  La empresa activa NUNCA se lee de la URL ni del cuerpo de
//  la petición: vive en sesiones_admin.empresa_activa y solo
//  cambia con la acción cambiar_empresa del AuthController.
//  Producción: los cambios de estructura van por migración
//  (dbd/migracion_multiempresa_v1.sql y _v2.sql).
// ============================================================

define('EMPRESA_SOLDYMEG', 1);
define('EMPRESA_VAMER', 2);
define('EMPRESA_DEFECTO', 2);

function empresasDisponibles(): array {
    return [
        EMPRESA_SOLDYMEG => 'SOLDYMEG',
        EMPRESA_VAMER    => 'VAMER',
    ];
}

function empresaNombre(int $id): string {
    return empresasDisponibles()[$id] ?? 'VAMER';
}

function empresaSlug(int $id): string {
    return $id === EMPRESA_SOLDYMEG ? 'soldymeg' : 'vamer';
}

/** Ruta base de archivos de una empresa: assets/uploads/<vamer|soldymeg>/<sub>/ */
function empresaUploadPath(int $id, string $sub): string {
    return 'assets/uploads/' . empresaSlug($id) . '/' . trim($sub, '/') . '/';
}

/**
 * Empresas que el usuario puede ver (tabla usuario_empresas).
 * Si la tabla aún no existe (migración v1 sin aplicar), devuelve ambas.
 */
function empresasPermitidas(int $usuario_id): array {
    static $cache = [];
    if (isset($cache[$usuario_id])) return $cache[$usuario_id];
    try {
        $stmt = getDB()->prepare("SELECT empresa_id FROM usuario_empresas WHERE usuario_id = ?");
        $stmt->execute([$usuario_id]);
        $ids = array_map('intval', array_column($stmt->fetchAll(), 'empresa_id'));
        $cache[$usuario_id] = $ids ?: array_keys(empresasDisponibles());
    } catch (Throwable $e) {
        $cache[$usuario_id] = array_keys(empresasDisponibles());
    }
    return $cache[$usuario_id];
}

/** Empresa inicial al entrar: VAMER si está permitida, si no la primera permitida. */
function empresaDefectoUsuario(int $usuario_id): int {
    $permitidas = empresasPermitidas($usuario_id);
    return in_array(EMPRESA_VAMER, $permitidas, true) ? EMPRESA_VAMER : (int)$permitidas[0];
}

/**
 * Empresa activa de la sesión actual (por token sm_token).
 * Si no hay sesión o la migración v1 no está aplicada, VAMER.
 */
function empresaActiva(): int {
    static $cache = null;
    if ($cache !== null) return $cache;
    $cache = EMPRESA_DEFECTO;
    try {
        $token = function_exists('getTokenFromRequest') ? getTokenFromRequest() : null;
        if ($token) {
            $stmt = getDB()->prepare(
                "SELECT empresa_activa FROM sesiones_admin WHERE token = ? AND estado = 'activa' LIMIT 1"
            );
            $stmt->execute([$token]);
            $row = $stmt->fetch();
            if ($row && isset($row['empresa_activa']) && isset(empresasDisponibles()[(int)$row['empresa_activa']])) {
                $cache = (int)$row['empresa_activa'];
            }
        }
    } catch (Throwable $e) {
        $cache = EMPRESA_DEFECTO;
    }
    return $cache;
}

/** Cambia la empresa activa de la sesión actual (solo si está permitida). */
function setEmpresaActiva(int $usuario_id, int $empresa_id): bool {
    if (!in_array($empresa_id, empresasPermitidas($usuario_id), true)) return false;
    try {
        $token = function_exists('getTokenFromRequest') ? getTokenFromRequest() : null;
        if (!$token) return false;
        $stmt = getDB()->prepare(
            "UPDATE sesiones_admin SET empresa_activa = ? WHERE token = ? AND estado = 'activa'"
        );
        return $stmt->execute([$empresa_id, $token]);
    } catch (Throwable $e) {
        return false;
    }
}

/** Fragmento WHERE por empresa activa, p. ej. "t.empresa_id = 2". */
function filtroEmpresa(string $alias = ''): string {
    $col = $alias !== '' ? $alias . '.empresa_id' : 'empresa_id';
    return $col . ' = ' . empresaActiva();
}

/** Alias corto de filtroEmpresa(). */
function whereEmpresa(string $alias = ''): string {
    return filtroEmpresa($alias);
}
