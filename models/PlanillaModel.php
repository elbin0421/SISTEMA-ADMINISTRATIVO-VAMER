<?php
// ============================================================
//  SOLDYMEG — PlanillaModel  (Fase 5 — Rev.2)
//  Planilla QUINCENAL. Sin IHSS/RAP/ISR/Vacaciones/13vo.
//  Seguro privado fijo por ubicación:
//    SOLDYMEG → L.359.74  |  VESTA → L.215.84
//  Hora extra:
//    SOLDYMEG → L.70/hr   |  VESTA → L.85/hr
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../models/EmpleadoModel.php';
require_once __DIR__ . '/../models/ReciboModel.php';
require_once __DIR__ . '/../models/AsistenciaModel.php';

class PlanillaModel {

    const SEGURO = ['SOLDYMEG' => 359.74, 'VESTA' => 215.84];
    const HE_RATE= ['SOLDYMEG' => 70.00,  'VESTA' => 85.00];

    /**
     * Calcula las líneas de un empleado para una quincena.
     * $extras = ['horas_extra'=>0, 'dias_faltados'=>0, 'abono_prestamo'=>0, 'abono_vale'=>0]
     * $quincena = '1ra' | '2da'  — el seguro solo se descuenta en la 2da quincena
     */
    public static function calcularEmpleado(array $emp, array $extras = [], string $quincena = '1ra'): array {
        $ubicacion       = $emp['ubicacion'] ?? 'SOLDYMEG';
        $salario_mensual = (float)$emp['salario_mensual'];
        $salario_quince  = round($salario_mensual / 2, 2);

        // Horas extra
        $horas_extra = (float)($extras['horas_extra'] ?? 0);
        $tarifa_he   = self::HE_RATE[$ubicacion] ?? 70;
        $monto_he    = round($horas_extra * $tarifa_he, 2);

        // Días faltados — descuento proporcional del salario quincenal (÷ 15 días)
        $dias_faltados  = (float)($extras['dias_faltados'] ?? 0);
        $monto_faltados = round(($salario_quince / 15) * $dias_faltados, 2);

        // Seguro privado — SOLO en 2da quincena, y solo si aplicar_seguro es true
        // Prioridad 1: valor enviado por JS en $extras['seguro_privado']
        // Prioridad 2: campo seguro_privado del empleado en BD ($emp)
        // Fallback:    constante por ubicación
        $aplicar_seguro  = $extras['aplicar_seguro'] ?? true;
        if (isset($extras['seguro_privado'])) {
            $monto_seguro = (float)$extras['seguro_privado'];
        } elseif (isset($emp['seguro_privado'])) {
            $monto_seguro = (float)$emp['seguro_privado'];
        } else {
            $monto_seguro = (float)(self::SEGURO[$ubicacion] ?? 0);
        }
        $seguro = ($quincena === '2da' && $aplicar_seguro) ? $monto_seguro : 0.00;

        // Abonos
        $abono_prestamo = (float)($extras['abono_prestamo'] ?? 0);
        $abono_vale     = (float)($extras['abono_vale']     ?? 0);

        $viatico_s1 = (float)($extras['viatico_s1'] ?? 0);
        $viatico_s2 = (float)($extras['viatico_s2'] ?? 0);
        $viatico_s3 = (float)($extras['viatico_s3'] ?? 0);
        $viatico_s4 = (float)($extras['viatico_s4'] ?? 0);
        $total_viaticos = $viatico_s1 + $viatico_s2 + $viatico_s3 + $viatico_s4;
        $total_deducciones = round($monto_faltados + $seguro + $abono_prestamo + $abono_vale, 2);
        $salario_neto      = round($salario_quince + $monto_he + $total_viaticos - $total_deducciones, 2);

        return [
            'empleado_id'         => (int)$emp['id_empleado'],
            'nombre'              => $emp['nombre'],
            'puesto'              => $emp['puesto'] ?? '',
            'ubicacion'           => $ubicacion,
            'tipo_contrato'       => $emp['tipo_contrato'],
            'salario_base'        => $salario_quince,
            'horas_extra'         => $horas_extra,
            'monto_horas_extra'   => $monto_he,
            'dias_faltados'       => $dias_faltados,
            'monto_dias_faltados' => $monto_faltados,
            'seguro_privado'      => $seguro,
            'aplicar_seguro'      => $aplicar_seguro ? 1 : 0,
            'abono_prestamo'      => $abono_prestamo,
            'abono_vale'          => $abono_vale,
            'viatico_s1'          => $viatico_s1,
            'viatico_s2'          => $viatico_s2,
            'viatico_s3'          => $viatico_s3,
            'viatico_s4'          => $viatico_s4,
            'otras_deducciones'   => 0,
            'total_deducciones'   => $total_deducciones,
            'salario_neto'        => $salario_neto,
            // Legacy siempre 0
            'ihss_empleado'       => 0,
            'ihss_patronal'       => 0,
            'rap_empleado'        => 0,
            'isr_mensual'         => 0,
            'vacaciones_acum'     => 0,
            'decimo_acum'         => 0,
        ];
    }

    /**
     * Vista previa (sin guardar).
     */
    public static function previsualizar(int $mes, int $anio, string $quincena = '1ra', array $extrasMap = [], int $empresa_id = 0): array {
        // MULTIEMPRESA: 0 nunca significa "todas"; siempre la empresa activa.
        $empresa_id = $empresa_id ?: empresaActiva();
        $empleados = EmpleadoModel::listar('activo', '', $empresa_id);
        $detalle   = [];
        foreach ($empleados as $emp) {
            $extras    = $extrasMap[$emp['id_empleado']] ?? [];
            $detalle[] = self::calcularEmpleado($emp, $extras, $quincena);
        }
        return [
            'mes'      => $mes,
            'anio'     => $anio,
            'quincena' => $quincena,
            'detalle'  => $detalle,
            'totales'  => self::sumarTotales($detalle),
        ];
    }

    /**
     * Genera y guarda la planilla quincenal.
     */
    public static function generar(int $mes, int $anio, string $quincena, string $fecha_pago, string $observaciones, array $extrasMap, int $usuario_id, int $excluirId = 0, int $empresa_id = 0, array $recibosIds = [], array $asistenciaIds = []): int {
        $pdo = getDB();
        // MULTIEMPRESA: la planilla siempre es de la empresa activa.
        $empresa_id = $empresa_id ?: empresaActiva();

        $sql = "SELECT id_planilla FROM planillas WHERE periodo_mes=? AND periodo_anio=? AND quincena=? AND empresa_id = ?";
        $params = [$mes, $anio, $quincena, $empresa_id];
        if ($excluirId > 0) {
            $sql .= " AND id_planilla != ?";
            $params[] = $excluirId;
        }
        $chk = $pdo->prepare($sql);
        $chk->execute($params);
        if ($chk->fetch()) {
            $empNombre = empresaNombre($empresa_id);
            throw new Exception("Ya existe la planilla de la {$quincena} quincena de " . self::nombreMes($mes) . " $anio" . ($empNombre ? " para $empNombre" : "") . ".");
        }

        $empleados = EmpleadoModel::listar('activo', '', $empresa_id);
        if (!$empleados) throw new Exception('No hay empleados activos.');

        $detalle = [];
        foreach ($empleados as $emp) {
            $extras    = $extrasMap[$emp['id_empleado']] ?? [];
            $detalle[] = self::calcularEmpleado($emp, $extras, $quincena);
        }
        $totales = self::sumarTotales($detalle);

        $pdo->beginTransaction();
        try {
            $pdo->prepare("
                INSERT INTO planillas
                  (periodo_mes, periodo_anio, quincena, fecha_pago,
                   total_salarios, total_ihss_emp, total_ihss_pat,
                   total_rap, total_isr, total_seguro,
                   total_deducciones, total_neto, observaciones, estado, usuario_id, empresa_id)
                VALUES (?,?,?,?,?,0,0,0,0,?,?,?,?,'borrador',?,?)
            ")->execute([
                $mes, $anio, $quincena, $fecha_pago,
                $totales['total_salarios'],
                $totales['total_seguro'],
                $totales['total_deducciones'],
                $totales['total_neto'],
                $observaciones,
                $usuario_id,
                $empresa_id,
            ]);
            $planilla_id = (int)$pdo->lastInsertId();

            $ins = $pdo->prepare("
                INSERT INTO detalle_planilla
                  (planilla_id, empleado_id, salario_base,
                   horas_extra, monto_horas_extra,
                   dias_faltados, monto_dias_faltados,
                   ihss_empleado, ihss_patronal, rap_empleado,
                   isr_mensual, seguro_privado, aplicar_seguro,
                   abono_prestamo, abono_vale,
                   viatico_s1, viatico_s2, viatico_s3, viatico_s4,
                   otras_deducciones, total_deducciones,
                   salario_neto, vacaciones_acum, decimo_acum, observaciones)
                VALUES (?,?,?,?,?,?,?,0,0,0,0,?,?,?,?,?,?,?,?,0,?,?,0,0,?)
            ");
            foreach ($detalle as $d) {
                $ins->execute([
                    $planilla_id,
                    $d['empleado_id'],
                    $d['salario_base'],
                    $d['horas_extra'],
                    $d['monto_horas_extra'],
                    $d['dias_faltados'],
                    $d['monto_dias_faltados'],
                    $d['seguro_privado'],
                    $d['aplicar_seguro'] ? 1 : 0,
                    $d['abono_prestamo'],
                    $d['abono_vale'],
                    $d['viatico_s1'] ?? 0,
                    $d['viatico_s2'] ?? 0,
                    $d['viatico_s3'] ?? 0,
                    $d['viatico_s4'] ?? 0,
                    $d['total_deducciones'],
                    $d['salario_neto'],
                    null,
                ]);
            }

            // Recibos (viáticos / adelantos / abonos) incluidos en esta planilla
            ReciboModel::aplicarAPlanilla($pdo, $planilla_id, $recibosIds);
            // Registros de tiempo extra / días faltados incluidos
            AsistenciaModel::aplicarAPlanilla($pdo, $planilla_id, $asistenciaIds);

            $pdo->commit();
            return $planilla_id;
        } catch (Exception $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function listar(int $empresa_id = 0): array {
        $pdo    = getDB();
        // MULTIEMPRESA: 0 nunca significa "todas"; siempre la empresa activa.
        $empresa_id = $empresa_id ?: empresaActiva();
        $where  = "WHERE p.quincena NOT IN ('catorceavo','aguinaldo') AND p.empresa_id = ?";
        $params = [$empresa_id];
        $stmt = $pdo->prepare("
            SELECT p.*, u.nombre AS usuario,
                   emp.nombre AS empresa_nombre,
                   (SELECT COUNT(*) FROM detalle_planilla dp WHERE dp.planilla_id = p.id_planilla) AS total_empleados
            FROM planillas p
            JOIN usuarios u ON u.id_usuario = p.usuario_id
            LEFT JOIN empresas emp ON emp.id_empresa = p.empresa_id
            $where
            ORDER BY p.periodo_anio DESC, p.periodo_mes DESC, p.quincena DESC
        ");
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function obtener(int $id): ?array {
        $pdo  = getDB();
        $stmt = $pdo->prepare("
            SELECT p.*, u.nombre AS usuario
            FROM planillas p
            JOIN usuarios u ON u.id_usuario = p.usuario_id
            WHERE p.id_planilla = ? AND p.empresa_id = ?
        ");
        $stmt->execute([$id, empresaActiva()]);
        $planilla = $stmt->fetch();
        if (!$planilla) return null;

        $det = $pdo->prepare("
            SELECT dp.*, CONCAT(e.nombres, ' ', e.apellidos) AS empleado, e.puesto, e.tipo_contrato,
                   e.ubicacion, e.banco, e.cuenta_banco
            FROM detalle_planilla dp
            JOIN empleados e ON e.id_empleado = dp.empleado_id
            WHERE dp.planilla_id = ?
            ORDER BY e.ubicacion ASC, e.apellidos ASC, e.nombres ASC
        ");
        $det->execute([$id]);
        $planilla['detalle'] = $det->fetchAll();
        return $planilla;
    }

    /**
     * Resumen mensual: consolida la 1ra y 2da quincena de un mes, por empleado.
     */
    public static function resumenMensual(int $mes, int $anio, int $empresa_id = 0): array {
        $pdo = getDB();
        // MULTIEMPRESA: 0 nunca significa "todas"; siempre la empresa activa.
        $empresa_id = $empresa_id ?: empresaActiva();
        $sql = "SELECT p.id_planilla, p.quincena, p.estado, p.empresa_id, p.total_neto,
                       emp.nombre AS empresa_nombre
                FROM planillas p
                LEFT JOIN empresas emp ON emp.id_empresa = p.empresa_id
                WHERE p.periodo_mes = ? AND p.periodo_anio = ? AND p.quincena IN ('1ra','2da') AND p.empresa_id = ?";
        $params = [$mes, $anio, $empresa_id];
        $sql .= ' ORDER BY p.quincena, p.id_planilla';
        $st = $pdo->prepare($sql); $st->execute($params);
        $planillas = $st->fetchAll();

        $filas = [];
        if ($planillas) {
            $ids = array_column($planillas, 'id_planilla');
            $in  = implode(',', array_fill(0, count($ids), '?'));
            $q = $pdo->prepare("
                SELECT dp.*, p.quincena,
                       CONCAT(e.nombres,' ',e.apellidos) AS empleado, e.puesto, e.ubicacion
                FROM detalle_planilla dp
                JOIN planillas p  ON p.id_planilla = dp.planilla_id
                JOIN empleados e  ON e.id_empleado = dp.empleado_id
                WHERE dp.planilla_id IN ($in)
                ORDER BY e.ubicacion, e.apellidos, e.nombres");
            $q->execute($ids);
            foreach ($q->fetchAll() as $d) {
                $k = (int)$d['empleado_id'];
                if (!isset($filas[$k])) {
                    $filas[$k] = [
                        'empleado_id' => $k, 'empleado' => $d['empleado'], 'puesto' => $d['puesto'], 'ubicacion' => $d['ubicacion'],
                        'neto_1ra' => null, 'neto_2da' => null,
                        'salario_base' => 0, 'horas_extra' => 0, 'monto_horas_extra' => 0, 'viaticos' => 0,
                        'dias_faltados' => 0, 'monto_dias_faltados' => 0, 'seguro_privado' => 0,
                        'abono_prestamo' => 0, 'abono_vale' => 0, 'total_deducciones' => 0, 'salario_neto' => 0,
                    ];
                }
                $f = &$filas[$k];
                $f['neto_' . $d['quincena']] = round(($f['neto_' . $d['quincena']] ?? 0) + (float)$d['salario_neto'], 2);
                $f['salario_base']        += (float)$d['salario_base'];
                $f['horas_extra']         += (float)$d['horas_extra'];
                $f['monto_horas_extra']   += (float)$d['monto_horas_extra'];
                $f['viaticos']            += (float)$d['viatico_s1'] + (float)$d['viatico_s2'] + (float)$d['viatico_s3'] + (float)$d['viatico_s4'];
                $f['dias_faltados']       += (float)$d['dias_faltados'];
                $f['monto_dias_faltados'] += (float)$d['monto_dias_faltados'];
                $f['seguro_privado']      += (float)$d['seguro_privado'];
                $f['abono_prestamo']      += (float)$d['abono_prestamo'];
                $f['abono_vale']          += (float)$d['abono_vale'];
                $f['total_deducciones']   += (float)$d['total_deducciones'];
                $f['salario_neto']        += (float)$d['salario_neto'];
                unset($f);
            }
        }
        $filas = array_values($filas);
        $campos = ['salario_base','horas_extra','monto_horas_extra','viaticos','dias_faltados','monto_dias_faltados',
                   'seguro_privado','abono_prestamo','abono_vale','total_deducciones','salario_neto'];
        $totales = array_fill_keys($campos, 0);
        $totales['neto_1ra'] = 0; $totales['neto_2da'] = 0;
        foreach ($filas as &$f) {
            foreach ($campos as $c) { $f[$c] = round($f[$c], 2); $totales[$c] += $f[$c]; }
            $totales['neto_1ra'] += (float)$f['neto_1ra']; $totales['neto_2da'] += (float)$f['neto_2da'];
        }
        unset($f);
        foreach ($totales as $c => $v) $totales[$c] = round($v, 2);

        return ['planillas' => $planillas, 'filas' => $filas, 'totales' => $totales];
    }

    public static function cerrar(int $id): bool {
        // MULTIEMPRESA: solo una planilla de la empresa activa.
        return getDB()->prepare("UPDATE planillas SET estado='cerrada' WHERE id_planilla=? AND empresa_id=?")
            ->execute([$id, empresaActiva()]);
    }

    public static function eliminar(int $id): bool {
        $pdo  = getDB();
        $stmt = $pdo->prepare("SELECT estado FROM planillas WHERE id_planilla=? AND empresa_id=?");
        $stmt->execute([$id, empresaActiva()]);
        $p = $stmt->fetch();
        if (!$p) throw new Exception('Planilla no encontrada.');
        if ($p['estado'] === 'cerrada') throw new Exception('No se puede eliminar una planilla cerrada.');
        // Liberar los recibos que se habían aplicado a esta planilla
        ReciboModel::liberarPlanilla($pdo, $id);
        AsistenciaModel::liberarPlanilla($pdo, $id);
        return $pdo->prepare("DELETE FROM planillas WHERE id_planilla=? AND empresa_id=?")->execute([$id, empresaActiva()]);
    }

    private static function sumarTotales(array $detalle): array {
        $t = [
            'total_salarios'    => 0, 'total_horas_extra'    => 0,
            'total_faltados'    => 0, 'total_seguro'         => 0,
            'total_prestamos'   => 0, 'total_vales'          => 0,
            'total_deducciones' => 0, 'total_neto'           => 0,
            'total_empleados'   => count($detalle),
            // Legacy (siempre 0)
            'total_ihss_emp'    => 0, 'total_ihss_pat'       => 0,
            'total_rap'         => 0, 'total_isr'            => 0,
        ];
        foreach ($detalle as $d) {
            $t['total_salarios']    += $d['salario_base'];
            $t['total_horas_extra'] += $d['monto_horas_extra'];
            $t['total_faltados']    += $d['monto_dias_faltados'];
            $t['total_seguro']      += $d['seguro_privado'];
            $t['total_prestamos']   += $d['abono_prestamo'];
            $t['total_vales']       += $d['abono_vale'];
            $t['total_deducciones'] += $d['total_deducciones'];
            $t['total_neto']        += $d['salario_neto'];
        }
        foreach ($t as $k => $v) {
            if (is_float($v)) $t[$k] = round($v, 2);
        }
        return $t;
    }

    public static function nombreMes(int $mes): string {
        return ['','Enero','Febrero','Marzo','Abril','Mayo','Junio',
                'Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'][$mes] ?? '';
    }
}
