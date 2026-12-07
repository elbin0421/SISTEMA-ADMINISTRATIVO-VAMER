<?php
// ============================================================
//  MULTIEMPRESA — instalador (solo línea de comandos)
//
//    php scripts/multiempresa_instalar.php                      → crea las BD de las empresas que falten
//                                                                  (clona estructura + triggers de VAMER, siembra roles/permisos/admin)
//                                                                  y ordena los archivos de VAMER en su carpeta propia.
//    php scripts/multiempresa_instalar.php --migrar-soldymeg    → además COPIA a SOLDYMEG los empleados/planillas que hoy
//                                                                  están en VAMER con empresa_id de SOLDYMEG (no borra nada).
//    php scripts/multiempresa_instalar.php --migrar-soldymeg --quitar-de-vamer
//                                                               → después de copiar, los elimina de VAMER (HAZ RESPALDO ANTES).
//
//  Es seguro repetirlo: no pisa BD con tablas existentes ni duplica datos.
// ============================================================
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Solo línea de comandos.'); }
require_once __DIR__ . '/../config/db.php';

$origen   = 'vamer';                       // empresa cuya BD ya existe y se usa como plantilla
$migrar   = in_array('--migrar-soldymeg', $argv, true);
$quitar   = in_array('--quitar-de-vamer', $argv, true);
$raiz     = realpath(__DIR__ . '/..');
$out      = fn(string $m) => print($m . "\n");

function conectarServidor(): PDO {
    return new PDO('mysql:host=' . DB_HOST . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
}
function q(string $n): string { return '`' . str_replace('`', '``', $n) . '`'; }
function sinDefiner(string $sql): string { return preg_replace('/DEFINER=`[^`]*`@`[^`]*`\s*/i', '', $sql); }

$srv = conectarServidor();
$dbOrigen = EMPRESAS[$origen]['db'];

// ── 1. Crear BD de las demás empresas ────────────────────────
foreach (EMPRESAS as $k => $e) {
    if ($k === $origen) continue;
    $db = $e['db'];
    $srv->exec('CREATE DATABASE IF NOT EXISTS ' . q($db) . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $n = (int)$srv->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = " . $srv->quote($db))->fetchColumn();
    if ($n > 0) { $out("[$k] La base $db ya tiene $n tablas: no se vuelve a clonar."); continue; }

    $out("[$k] Clonando estructura de $dbOrigen → $db ...");
    $srv->exec('USE ' . q($dbOrigen));
    $objs = $srv->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM);
    $tablas = []; $vistas = [];
    foreach ($objs as $o) { if (strtoupper($o[1]) === 'VIEW') $vistas[] = $o[0]; else $tablas[] = $o[0]; }
    $ddl = [];
    foreach ($tablas as $t) $ddl[$t] = $srv->query('SHOW CREATE TABLE ' . q($t))->fetch(PDO::FETCH_NUM)[1];
    $vddl = [];
    foreach ($vistas as $v) $vddl[$v] = sinDefiner($srv->query('SHOW CREATE VIEW ' . q($v))->fetch(PDO::FETCH_NUM)[1]);
    $trig = [];
    foreach ($srv->query('SHOW TRIGGERS')->fetchAll() as $t) {
        $r = $srv->query('SHOW CREATE TRIGGER ' . q($t['Trigger']))->fetch(PDO::FETCH_NUM);
        $trig[$t['Trigger']] = sinDefiner($r[2]);
    }
    $srv->exec('USE ' . q($db));
    $srv->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach ($ddl as $t => $sql) { $srv->exec($sql); }
    foreach ($vddl as $v => $sql) { $srv->exec($sql); }
    foreach ($trig as $t => $sql) { $srv->exec($sql); }
    $srv->exec('SET FOREIGN_KEY_CHECKS=1');
    $out("     " . count($ddl) . " tablas, " . count($vddl) . " vistas, " . count($trig) . " triggers.");

    // ── Datos iniciales (sin datos de negocio ni credenciales de VAMER) ──
    $s = q($dbOrigen); $d = q($db);
    $srv->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach (['roles', 'permisos', 'departamentos', 'categorias_material'] as $t) {
        if (isset($ddl[$t])) { $srv->exec("INSERT INTO $d." . q($t) . " SELECT * FROM $s." . q($t)); }
    }
    $srv->exec("INSERT INTO $d.`empresas` SELECT * FROM $s.`empresas` WHERE id_empresa = " . (int)$e['empresa_id']);
    // Solo los usuarios Administrador (misma contraseña que en VAMER: cámbiala al entrar)
    $srv->exec("INSERT INTO $d.`usuarios` SELECT * FROM $s.`usuarios` WHERE rol_id = (SELECT id_rol FROM $s.`roles` WHERE nombre = 'Administrador' LIMIT 1)");
    $srv->exec("UPDATE $d.`usuarios` SET empleado_id = NULL");
    if (isset($ddl['carnets_empresa'])) $srv->exec("INSERT IGNORE INTO $d.`carnets_empresa` (empresa_id, nombre_mostrado) SELECT id_empresa, nombre FROM $d.`empresas`");
    if (isset($ddl['backup_config'])) { try { $srv->exec("INSERT IGNORE INTO $d.`backup_config` (id) VALUES (1)"); } catch (Throwable $x) {} }
    $srv->exec('SET FOREIGN_KEY_CHECKS=1');
    $out("     Datos iniciales: roles, permisos, departamentos, categorías, empresa y usuarios Administrador.");
}

// ── 2. Ordenar archivos y rutas de VAMER (assets/uploads/vamer/...) ──
$out("[$origen] Ordenando archivos y rutas...");
$pdoV = getDB($origen);
foreach (['empleados', 'carnets', 'ordenes'] as $sub) {
    $viejo = "$raiz/assets/uploads/$sub"; $nuevo = "$raiz/assets/uploads/$origen/$sub";
    if (is_dir($viejo) && !is_dir($nuevo)) {
        if (!is_dir(dirname($nuevo))) mkdir(dirname($nuevo), 0755, true);
        rename($viejo, $nuevo); $out("     Carpeta movida: assets/uploads/$sub → assets/uploads/$origen/$sub");
    }
}
$rutas = [['empleados', 'foto', 'empleados'], ['carnets', 'fondo_imagen', 'carnets'], ['carnets_empresa', 'logo', 'carnets'], ['carnets_empresa', 'firma', 'carnets'], ['orden_fotos', 'ruta', 'ordenes']];
foreach ($rutas as [$t, $c, $sub]) {
    try {
        foreach (["assets/uploads/$sub/", "uploads/$sub/"] as $pref) {
            $pdoV->prepare("UPDATE " . q($t) . " SET " . q($c) . " = CONCAT('assets/uploads/$origen/$sub/', SUBSTRING(" . q($c) . ", ?)) WHERE " . q($c) . " LIKE ?")
                 ->execute([strlen($pref) + 1, $pref . '%']);
        }
    } catch (Throwable $x) { $out("     (omitido $t.$c: " . $x->getMessage() . ')'); }
}
// Respaldos antiguos de VAMER → backups/vamer/
if (!is_dir("$raiz/backups/$origen")) @mkdir("$raiz/backups/$origen", 0750, true);
foreach (glob("$raiz/backups/*backup_*") ?: [] as $f) { if (is_file($f)) { rename($f, "$raiz/backups/$origen/" . basename($f)); } }

// ── 3. (Opcional) Pasar a SOLDYMEG los empleados/planillas que están en VAMER con su empresa_id ──
if ($migrar) {
    $dest = 'soldymeg'; $eid = (int)EMPRESAS[$dest]['empresa_id']; $dbD = q(EMPRESAS[$dest]['db']); $dbS = q($dbOrigen);
    $pdo = getDB($origen);
    $hay = (int)$pdo->query("SELECT COUNT(*) FROM empleados WHERE empresa_id = $eid")->fetchColumn();
    $out("[migración] Empleados de SOLDYMEG hallados en VAMER: $hay");
    if ($hay > 0) {
        $cols = function (string $col) use ($pdo, $dbOrigen) {
            $st = $pdo->prepare("SELECT DISTINCT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND COLUMN_NAME = ? AND TABLE_NAME NOT IN ('usuarios','orden_tecnicos') AND TABLE_NAME IN (SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE='BASE TABLE')");
            $st->execute([$dbOrigen, $col, $dbOrigen]); return $st->fetchAll(PDO::FETCH_COLUMN);
        };
        $porEmpleado = array_values(array_diff($cols('empleado_id'), ['empleados']));
        $porPlanilla = array_values(array_diff($cols('planilla_id'), ['planillas']));
        $subEmp = "SELECT id_empleado FROM $dbS.`empleados` WHERE empresa_id = $eid";
        $subPla = "SELECT id_planilla FROM $dbS.`planillas` WHERE empresa_id = $eid";
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        $n = $pdo->exec("INSERT IGNORE INTO $dbD.`empleados` SELECT * FROM $dbS.`empleados` WHERE empresa_id = $eid"); $out("     empleados: $n");
        $n = $pdo->exec("INSERT IGNORE INTO $dbD.`planillas` SELECT * FROM $dbS.`planillas` WHERE empresa_id = $eid"); $out("     planillas: $n");
        foreach ($porEmpleado as $t) { $n = $pdo->exec("INSERT IGNORE INTO $dbD." . q($t) . " SELECT * FROM $dbS." . q($t) . " WHERE empleado_id IN ($subEmp)"); $out("     $t: $n"); }
        foreach ($porPlanilla as $t)  { $n = $pdo->exec("INSERT IGNORE INTO $dbD." . q($t) . " SELECT * FROM $dbS." . q($t) . " WHERE planilla_id IN ($subPla)"); $out("     $t: $n"); }
        // Logo/firma de carnets de esa empresa
        try { $pdo->exec("INSERT IGNORE INTO $dbD.`carnets_empresa` SELECT * FROM $dbS.`carnets_empresa` WHERE empresa_id = $eid"); } catch (Throwable $x) {}
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');

        // Archivos (fotos, fondos, logo, firma) → carpeta de SOLDYMEG, y rutas actualizadas en su BD
        $pdoD = getDB($dest);
        foreach ([['empleados', 'foto', 'empleados'], ['carnets', 'fondo_imagen', 'carnets'], ['carnets_empresa', 'logo', 'carnets'], ['carnets_empresa', 'firma', 'carnets']] as [$t, $c, $sub]) {
            try {
                foreach ($pdoD->query("SELECT " . q($c) . " AS r FROM " . q($t) . " WHERE " . q($c) . " LIKE 'assets/uploads/$origen/%'")->fetchAll(PDO::FETCH_COLUMN) as $r) {
                    $dst = str_replace("assets/uploads/$origen/", "assets/uploads/$dest/", $r);
                    if (!is_dir(dirname("$raiz/$dst"))) mkdir(dirname("$raiz/$dst"), 0755, true);
                    if (is_file("$raiz/$r")) copy("$raiz/$r", "$raiz/$dst");
                    $pdoD->prepare("UPDATE " . q($t) . " SET " . q($c) . " = ? WHERE " . q($c) . " = ?")->execute([$dst, $r]);
                }
            } catch (Throwable $x) { $out("     (archivos $t.$c omitidos: " . $x->getMessage() . ')'); }
        }

        if ($quitar) {
            $out("[migración] Quitando de VAMER lo que ahora es de SOLDYMEG...");
            $pdo->beginTransaction();
            try {
                $pdo->exec("UPDATE usuarios SET empleado_id = NULL WHERE empleado_id IN ($subEmp)");
                foreach (array_reverse($porPlanilla) as $t) $pdo->exec("DELETE FROM " . q($t) . " WHERE planilla_id IN ($subPla)");
                foreach (array_reverse($porEmpleado) as $t) $pdo->exec("DELETE FROM " . q($t) . " WHERE empleado_id IN ($subEmp)");
                $pdo->exec("DELETE FROM planillas WHERE empresa_id = $eid");
                $pdo->exec("DELETE FROM empleados WHERE empresa_id = $eid");
                try { $pdo->exec("DELETE FROM carnets_empresa WHERE empresa_id = $eid"); } catch (Throwable $x) {}
                $pdo->exec("DELETE FROM empresas WHERE id_empresa = $eid");
                $pdo->commit();
                $out("     Listo. (Los archivos originales de esas fotos quedan en assets/uploads/$origen/ y puedes borrarlos manualmente.)");
            } catch (Throwable $x) { $pdo->rollBack(); $out("     NO se quitó nada de VAMER (se revirtió): " . $x->getMessage()); }
        } else {
            $out("     Copiado. Verifica en SOLDYMEG y, si todo está bien, repite con --quitar-de-vamer.");
        }
    }
}
$out("Terminado.");
