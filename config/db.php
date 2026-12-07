<?php
// ============================================================
//  MULTIEMPRESA (una sola base de datos) — Configuración
//  La empresa activa NO se elige aquí: vive en la sesión
//  (ver config/empresa.php y config/auth.php).
//
//  EN EL HOSTING hay que poner los datos de TU base de datos:
//  en el panel (cPanel > Bases de datos MySQL) crea o busca la
//  base y el usuario, y cambia los 4 valores de abajo por esos
//  datos. En hosting compartido la base y el usuario casi nunca
//  se llaman "vamer_admin" y "root": suelen llevar un prefijo
//  (ej: "miusuario_vamer_admin"). Si no coinciden, el sistema
//  responde {"error":"Error de conexión a la base de datos."}
//  También se pueden poner por variables de entorno del
//  servidor (DB_HOST, DB_NAME, DB_USER, DB_PASS).
// ============================================================

require_once __DIR__ . '/empresa.php';

define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_NAME', getenv('DB_NAME') ?: 'vamer_admin');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');
define('DB_CHARSET', 'utf8mb4');

// Tiempo de expiración de sesión en horas
define('SESSION_HOURS', 8);

function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            http_response_code(500);
            die(json_encode(['error' => 'Error de conexión a la base de datos.']));
        }
    }
    return $pdo;
}
