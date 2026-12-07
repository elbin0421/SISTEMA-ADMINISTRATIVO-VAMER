<?php
require_once __DIR__ . '/../config/db.php';

class DepartamentoModel {

    public static function listar(string $estado = 'activo'): array {
        // MULTIEMPRESA: solo departamentos de la empresa activa.
        $st = getDB()->prepare("SELECT * FROM departamentos WHERE empresa_id = ?" . ($estado !== 'todos' ? " AND estado = ?" : '') . " ORDER BY nombre");
        $st->execute($estado !== 'todos' ? [empresaActiva(), $estado] : [empresaActiva()]);
        return $st->fetchAll();
    }

    public static function crear(string $nombre, string $descripcion = ''): int {
        $pdo = getDB();
        // MULTIEMPRESA: el departamento nace en la empresa activa.
        $pdo->prepare("INSERT INTO departamentos (empresa_id, nombre, descripcion) VALUES (?,?,?)")
            ->execute([empresaActiva(), trim($nombre), trim($descripcion)]);
        return (int)$pdo->lastInsertId();
    }

    public static function actualizar(int $id, string $nombre, string $descripcion = ''): void {
        // MULTIEMPRESA: solo un departamento de la empresa activa.
        getDB()->prepare("UPDATE departamentos SET nombre=?, descripcion=? WHERE id_departamento=? AND empresa_id=?")
               ->execute([trim($nombre), trim($descripcion), $id, empresaActiva()]);
    }

    public static function cambiarEstado(int $id, string $estado): void {
        // MULTIEMPRESA: solo un departamento de la empresa activa.
        getDB()->prepare("UPDATE departamentos SET estado=? WHERE id_departamento=? AND empresa_id=?")
               ->execute([$estado, $id, empresaActiva()]);
    }
}
