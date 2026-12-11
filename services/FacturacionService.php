<?php
// ============================================================
//  SOLDYMEG — FacturacionService  (Fase 3)
//  Orquesta el flujo: Cotización aprobada → Factura → Pago
// ============================================================
require_once __DIR__ . '/../models/FacturaModel.php';
require_once __DIR__ . '/../models/PagoModel.php';
require_once __DIR__ . '/../models/CotizacionModel.php';
require_once __DIR__ . '/../helpers/Calculos.php';

class FacturacionService {

    /**
     * Flujo completo: cotización aprobada → factura emitida.
     */
    public static function facturarCotizacion(int $cotizacion_id, array $opciones, int $usuario_id): array {
        $factura_id = FacturaModel::crearDesdeCotizacion($cotizacion_id, $opciones, $usuario_id);
        $factura    = FacturaModel::obtener($factura_id);
        return ['ok' => true, 'factura' => $factura];
    }

    /**
     * Factura directa (sin cotización previa).
     */
    public static function crearDirecta(array $opciones, array $items, int $usuario_id): array {
        $factura_id = FacturaModel::crearDirecta($opciones, $items, $usuario_id);
        $factura    = FacturaModel::obtener($factura_id);
        return ['ok' => true, 'factura' => $factura];
    }

    /**
     * Registrar pago parcial o total de una factura.
     */
    public static function registrarPago(int $factura_id, array $datos, int $usuario_id): array {
        $factura = FacturaModel::obtener($factura_id);
        if (!$factura) throw new Exception('Factura no encontrada.');
        if ($factura['estado'] === 'anulada') throw new Exception('No se puede pagar una factura anulada.');

        $ya_pagado = PagoModel::totalPagadoPorFactura($factura_id);
        $pendiente = (float)$factura['total'] - $ya_pagado;

        if ((float)$datos['monto'] > $pendiente + 0.01) {
            throw new Exception("El monto excede el saldo pendiente (L. " . number_format($pendiente, 2) . ").");
        }

        $datos['factura_id'] = $factura_id;
        $datos['cliente_id'] = $factura['cliente_id'];
        $datos['retencion_isr'] = (float)($datos['retencion_isr'] ?? 0);
        $datos['retencion_isv'] = (float)($datos['retencion_isv'] ?? 0);
        PagoModel::registrar($datos, $usuario_id);

        // Actualizar estado de factura
        $nuevo_pagado = $ya_pagado + (float)$datos['monto'];
        if ($nuevo_pagado >= (float)$factura['total'] - 0.01) {
            getDB()->prepare("UPDATE facturas SET estado='pagada' WHERE id_factura=? AND " . filtroEmpresa())
                   ->execute([$factura_id]);
        }

        $retenciones = PagoModel::totalRetencionesPorFactura($factura_id);
        return [
            'ok'           => true,
            'pagado'       => $nuevo_pagado,
            'pendiente'    => max(0, (float)$factura['total'] - $nuevo_pagado),
            'retencion_isr'=> $retenciones['total_isr'],
            'retencion_isv'=> $retenciones['total_isv'],
            'monto_neto'   => $retenciones['total_neto'],
        ];
    }

    /**
     * Anular factura con motivo.
     */
    public static function anular(int $factura_id, string $motivo, int $usuario_id): array {
        FacturaModel::anular($factura_id, $motivo, $usuario_id);
        return ['ok' => true];
    }

    /**
     * Libro de ventas mensual con resumen.
     */
    public static function libroVentas(string $mes, string $anio): array {
        return FacturaModel::libroVentas($mes, $anio);
    }

    /**
     * Factura múltiples cotizaciones en una sola factura.
     * Todas las cotizaciones deben ser del mismo cliente y estar aprobadas.
     */
    public static function facturarMultiples(array $cotizacion_ids, array $opciones, int $usuario_id): array {
        require_once __DIR__ . '/../models/CotizacionModel.php';
        $pdo = getDB();

        $cotizacion_ids = array_map('intval', $cotizacion_ids);
        if (empty($cotizacion_ids)) throw new Exception('Sin cotizaciones seleccionadas.');

        // Cargar y validar todas las cotizaciones
        $cotizaciones = [];
        $cliente_id   = null;
        foreach ($cotizacion_ids as $cid) {
            $cot = CotizacionModel::obtener($cid);
            if (!$cot) throw new Exception("Cotización #$cid no encontrada.");
            if ($cot['estado'] !== 'aprobada_cliente')
                throw new Exception("Cotización {$cot['numero_cotizacion']} no está aprobada.");
            if ($bloq = CotizacionModel::bloqueoFacturacion($cid)) throw new Exception($bloq);
            // Verificar que no tenga factura activa
            $chk = $pdo->prepare("SELECT id_factura FROM facturas WHERE cotizacion_id=? AND estado!='anulada' AND " . filtroEmpresa() . " LIMIT 1");
            $chk->execute([$cid]);
            if ($chk->fetch())
                throw new Exception("La cotización {$cot['numero_cotizacion']} ya fue facturada.");
            // Mismo cliente
            if ($cliente_id === null) $cliente_id = (int)$cot['cliente_id'];
            elseif ((int)$cot['cliente_id'] !== $cliente_id)
                throw new Exception("Todas las cotizaciones deben ser del mismo cliente.");
            $cotizaciones[] = $cot;
        }

        // Obtener CAI activo
        $cai = FacturaModel::obtenerCAIParaEmitir();

        // Usar correlativo_actual directamente (ya es el número a emitir)
        $numero = $cai['correlativo_actual'];
        // El siguiente se calculará al actualizar el CAI

        // Sumar totales de todas las cotizaciones
        // La factura SIEMPRE calcula ISV 15%, aunque la cotización (cliente exento, p.ej. CARGILL) no lo lleve
        $subtotal = 0; $isv = 0; $total = 0;
        foreach ($cotizaciones as $ct) {
            $sub_c = (float)$ct['subtotal_comercial'];
            $subtotal += $sub_c;
            if (Calculos::clienteAplicaISV((int)$ct['cliente_id'])) {
                $isv   += (float)$ct['isv'];
                $total += (float)$ct['total'];
            } else {
                $isv_c  = round($sub_c * Calculos::ISV, 2);
                $isv   += $isv_c;
                $total += round($sub_c + $isv_c, 2);
            }
        }

        $orden_id = $cotizaciones[0]['orden_id'] ?? null;

        $pdo->beginTransaction();
        try {
            $pdo->prepare("
                INSERT INTO facturas
                  (empresa_id, numero_factura, cai_id, cliente_id, cotizacion_id, orden_id,
                   usuario_id, fecha, subtotal, isv, total,
                   metodo_pago, referencia_pago, observaciones, estado)
                VALUES (" . empresaActiva() . ",?,?,?,?,?,?,CURDATE(),?,?,?,?,?,?,?)
            ")->execute([
                $numero, $cai['id_cai'], $cliente_id,
                $cotizacion_ids[0],  // cotizacion principal (primera)
                $orden_id, $usuario_id,
                round($subtotal, 2), round($isv, 2), round($total, 2),
                $opciones['metodo_pago']     ?? 'efectivo',
                $opciones['referencia_pago'] ?? null,
                $opciones['observaciones']   ?? null,
                'emitida',
            ]);
            $factura_id = (int)$pdo->lastInsertId();

            // Avanzar correlativo en CAI al siguiente
            $partes2  = explode('-', $numero);
            $seq2     = (int)end($partes2) + 1;
            $prefijo2 = implode('-', array_slice($partes2, 0, 3));
            $siguiente = $prefijo2 . '-' . str_pad($seq2, 8, '0', STR_PAD_LEFT);
            $pdo->prepare("UPDATE cai_facturacion SET correlativo_actual=? WHERE id_cai=? AND " . filtroEmpresa())
                ->execute([$siguiente, $cai['id_cai']]);

            // Copiar ítems de todas las cotizaciones + marcar facturadas
            $insItem = $pdo->prepare("
                INSERT INTO detalle_factura
                  (empresa_id, factura_id, tipo, descripcion, cantidad, precio_unitario,
                   subtotal_base, subtotal_final)
                VALUES (" . empresaActiva() . ",?,?,?,?,?,?,?)
            ");
            foreach ($cotizaciones as $cot) {
                // $cot['detalle'] viene de CotizacionModel::obtener()
                foreach (($cot['detalle'] ?? []) as $it) {
                    $insItem->execute([
                        $factura_id,
                        $it['tipo']            ?? 'material',
                        $it['descripcion'],
                        $it['cantidad'],
                        $it['precio_unitario'],
                        $it['subtotal_base']   ?? 0,
                        $it['subtotal_final']  ?? 0,
                    ]);
                }
                // Marcar cotización como facturada
                $pdo->prepare("UPDATE cotizaciones SET estado='facturada' WHERE id_cotizacion=? AND " . filtroEmpresa())
                    ->execute([$cot['id_cotizacion']]);
                $pdo->prepare("UPDATE ordenes_trabajo SET estado='facturada' WHERE cotizacion_origen_id=? AND estado IN ('finalizada','cotizado') AND " . filtroEmpresa())
                    ->execute([$cot['id_cotizacion']]);
            }

            // Si es contado, marcar como pagada
            if (($opciones['metodo_pago'] ?? '') !== 'credito') {
                $pdo->prepare("UPDATE facturas SET estado='pagada' WHERE id_factura=? AND " . filtroEmpresa())
                    ->execute([$factura_id]);
            }

            $pdo->commit();
            $factura = FacturaModel::obtener($factura_id);
            return ['ok' => true, 'factura' => $factura];
        } catch (Exception $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Factura varios movimientos (MAERSK/ALPLA) pendientes en una sola factura.
     * Todos los movimientos deben ser del mismo cliente y estar en estado 'pendiente'.
     */
    public static function facturarMovimientos(array $movimiento_ids, array $opciones, int $usuario_id): array {
        require_once __DIR__ . '/../models/MovimientoModel.php';

        $movimiento_ids = array_map('intval', $movimiento_ids);
        if (empty($movimiento_ids)) throw new Exception('Sin movimientos seleccionados.');

        $movimientos = [];
        $cliente_id  = null;
        foreach ($movimiento_ids as $mid) {
            $mov = MovimientoModel::obtener($mid);
            if (!$mov) throw new Exception("Movimiento #$mid no encontrado.");
            if ($mov['estado'] !== 'pendiente')
                throw new Exception("El movimiento #$mid ya fue facturado o está anulado.");
            if (empty($mov['cliente_id']))
                throw new Exception("El movimiento #$mid no tiene cliente asignado.");
            if ($cliente_id === null) $cliente_id = (int)$mov['cliente_id'];
            elseif ((int)$mov['cliente_id'] !== $cliente_id)
                throw new Exception('Todos los movimientos deben ser del mismo cliente.');
            $movimientos[] = $mov;
        }

        // Armar los ítems de la factura a partir de cada movimiento,
        // o un único ítem con descripción personalizada si se indicó.
        $descripcionFactura = trim($opciones['descripcion_factura'] ?? '');
        $items = [];
        if ($descripcionFactura !== '') {
            $totalTarifas = array_sum(array_map(fn($m) => (float)$m['tarifa'], $movimientos));
            $items[] = [
                'tipo'            => 'movimiento',
                'descripcion'     => $descripcionFactura,
                'cantidad'        => 1,
                'precio_unitario' => $totalTarifas,
            ];
        } else {
            foreach ($movimientos as $mov) {
                $partes = array_filter([
                    $mov['tipo'],
                    $mov['flete']      ?: null,
                    $mov['destino']    ? 'Destino: ' . $mov['destino']       : null,
                    $mov['contenedor'] ? 'Contenedor: ' . $mov['contenedor'] : null,
                ]);
                $items[] = [
                    'tipo'            => 'movimiento',
                    'descripcion'     => implode(' · ', $partes),
                    'cantidad'        => 1,
                    'precio_unitario' => (float)$mov['tarifa'],
                ];
            }
        }

        // Combustible cobrado directamente por el cliente: se resta del monto a facturar
        // (no se muestra como "Descuento" en la factura, solo queda anotado en Observaciones).
        $combustible = round((float)($opciones['combustible'] ?? 0), 2);
        if ($combustible > 0) {
            $ultimo = count($items) - 1;
            $items[$ultimo]['precio_unitario'] = max(0, round($items[$ultimo]['precio_unitario'] - $combustible, 2));

            $notaCombustible = 'Se dedujo L. ' . number_format($combustible, 2) . ' por combustible cobrado directamente por el cliente.';
            $obsExistente = trim($opciones['observaciones'] ?? '');
            $opciones['observaciones'] = $obsExistente !== '' ? $obsExistente . ' | ' . $notaCombustible : $notaCombustible;
        }

        $opciones['cliente_id'] = $cliente_id;

        // FacturaModel::crearDirecta ya maneja su propia transacción internamente.
        $factura_id = FacturaModel::crearDirecta($opciones, $items, $usuario_id);
        MovimientoModel::marcarFacturados($movimiento_ids, $factura_id);

        $factura = FacturaModel::obtener($factura_id);
        return ['ok' => true, 'factura' => $factura];
    }

}