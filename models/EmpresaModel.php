<?php
require_once __DIR__ . '/../config/db.php';
class EmpresaModel {
    public static function listar(): array {
        return getDB()->query("SELECT * FROM empresas WHERE activo=1 ORDER BY nombre")->fetchAll();
    }

    public static function obtener(int $id): ?array {
        $stmt = getDB()->prepare("SELECT * FROM empresas WHERE id_empresa = ? LIMIT 1");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Datos de la empresa DEL DOCUMENTO (no la activa) para el
     * encabezado de cotizaciones y facturas. Si la migración v2
     * no está aplicada (sin columnas correo/logo/nombre_comercial),
     * usa los valores históricos de VAMER como respaldo.
     */
    public static function paraDocumento(int $id): array {
        $row = self::obtener($id);
        $esVamer = $id === EMPRESA_VAMER;
        $respaldo = [
            'id_empresa'       => $id,
            'nombre'           => $esVamer ? 'VAMER' : 'SOLDYMEG',
            'nombre_comercial' => $esVamer ? 'VENTAS AMERICA S. DE R.L' : 'SOLDYMEG',
            'rtn'              => $esVamer ? '05019026315890' : null,
            'direccion'        => $esVamer ? 'Col. San Sebastián, Calpules, a dos cuadras de CA-13, San Pedro Sula, Cortés' : null,
            'telefono'         => $esVamer ? '9941-8647 | 9596-9903' : null,
            'correo'           => $esVamer ? 'vamerhn@gmail.com' : null,
            'logo'             => $esVamer ? 'assets/img/VAMER.png' : null,
        ];
        if (!$row) return $respaldo;
        foreach (['nombre_comercial', 'rtn', 'direccion', 'telefono', 'correo', 'logo'] as $campo) {
            if (!empty($row[$campo])) $respaldo[$campo] = $row[$campo];
        }
        if (!empty($row['nombre'])) $respaldo['nombre'] = $row['nombre'];
        return $respaldo;
    }

    /** URL web del logo de la empresa (o null si no tiene). */
    public static function logoUrl(?string $logo): ?string {
        if (!$logo) return null;
        if (str_starts_with($logo, 'http') || str_starts_with($logo, '/')) return $logo;
        return '/admin/' . ltrim($logo, '/');
    }

    /**
     * Actualiza SOLO la empresa activa y SOLO los campos presentes
     * en la petición (actualización parcial: lo no enviado no se borra).
     */
    public static function actualizar(int $id, array $datos): bool {
        $permitidos = ['nombre', 'nombre_comercial', 'rtn', 'direccion', 'telefono', 'correo', 'logo'];
        $sets = [];
        $params = [];
        foreach ($permitidos as $campo) {
            if (!array_key_exists($campo, $datos)) continue;
            $valor = trim((string)$datos[$campo]);
            if ($campo === 'correo' && $valor !== '' && !filter_var($valor, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Correo no válido.');
            }
            $limite = $campo === 'logo' ? 255 : ($campo === 'nombre_comercial' ? 150 : ($campo === 'correo' ? 150 : ($campo === 'direccion' ? 255 : ($campo === 'rtn' ? 20 : 100))));
            $valor = function_exists('mb_substr') ? mb_substr($valor, 0, $limite) : substr($valor, 0, $limite);
            $sets[] = "`$campo` = ?";
            $params[] = $valor === '' ? null : $valor;
        }
        if (!$sets) return false;
        $params[] = $id;
        $stmt = getDB()->prepare("UPDATE empresas SET " . implode(', ', $sets) . " WHERE id_empresa = ?");
        return $stmt->execute($params);
    }

    /**
     * Guarda un logo enviado como data URL (png/jpg, máx 3 MB) en
     * assets/uploads/<slug>/logo_<timestamp>.<ext> y devuelve la ruta.
     */
    public static function guardarLogo(int $id, string $dataUrl): string {
        if (!preg_match('#^data:image/(png|jpe?g);base64,#i', $dataUrl, $m)) {
            throw new InvalidArgumentException('El logo debe ser una imagen PNG o JPG.');
        }
        $bin = base64_decode(substr($dataUrl, strpos($dataUrl, ',') + 1), true);
        if ($bin === false || strlen($bin) > 3 * 1024 * 1024) {
            throw new InvalidArgumentException('El logo es inválido o pesa más de 3 MB.');
        }
        $ext = strtolower($m[1]) === 'jpeg' ? 'jpg' : strtolower($m[1]);
        $rel = empresaUploadPath($id, 'carnets') . 'logo_' . time() . '.' . $ext;
        $abs = __DIR__ . '/../' . $rel;
        if (!is_dir(dirname($abs))) mkdir(dirname($abs), 0755, true);
        if (file_put_contents($abs, $bin) === false) {
            throw new RuntimeException('No se pudo guardar el logo.');
        }
        return $rel;
    }
}
