<?php
// ============================================================
//  Aplica un archivo .sql a la BD de CADA empresa (para migraciones futuras).
//    php scripts/aplicar_sql_todas.php database/mi_migracion.sql [empresa]
//  Importante: el archivo no debe usar DELIMITER (triggers); para eso, ejecútalo a mano en cada BD.
// ============================================================
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Solo línea de comandos.'); }
require_once __DIR__ . '/../config/db.php';
$f = $argv[1] ?? '';
if (!is_file($f)) { fwrite(STDERR, "Uso: php scripts/aplicar_sql_todas.php archivo.sql [empresa]\n"); exit(1); }
$sql = file_get_contents($f);
foreach (isset($argv[2]) ? [$argv[2]] : array_keys(EMPRESAS) as $k) {
    if (!empresaValida($k)) { echo "Empresa inválida: $k\n"; continue; }
    try {
        $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . EMPRESAS[$k]['db'] . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => true, PDO::MYSQL_ATTR_MULTI_STATEMENTS => true]);
        $pdo->exec($sql);
        echo "[$k] OK\n";
    } catch (Throwable $e) { echo "[$k] ERROR: " . $e->getMessage() . "\n"; }
}
