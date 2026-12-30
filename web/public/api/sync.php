<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__, 2) . '/config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
    exit;
}

$authHeader = $_SERVER['HTTP_AUTHORIZATION']
    ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
    ?? '';

if ($authHeader === '' && function_exists('getallheaders')) {
    $headers = array_change_key_case(getallheaders(), CASE_LOWER);
    $authHeader = $headers['authorization'] ?? '';
}

$tokenEsperado = (string) env('SYNC_API_TOKEN', '');
$tokenRecibido = str_starts_with($authHeader, 'Bearer ')
    ? trim(substr($authHeader, 7))
    : '';

if ($tokenEsperado === '' || !hash_equals($tokenEsperado, $tokenRecibido)) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Token inválido']);
    exit;
}

$rawBody = file_get_contents('php://input');
$data = json_decode((string) $rawBody, true);

if (!is_array($data) || empty($data['tipo']) || !array_key_exists('payload', $data)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'JSON inválido: se requiere tipo y payload']);
    exit;
}

function cortar(?string $val, int $max): ?string
{
    if ($val === null) {
        return null;
    }
    $val = trim($val);
    if ($val === '') {
        return null;
    }
    return mb_substr($val, 0, $max, 'UTF-8');
}

function sincronizarRecibos(PDO $pdo, array $lote): array
{
    $stmtBuscar = $pdo->prepare('SELECT id FROM recibos WHERE valery_uid = ? LIMIT 1');

    $stmtUpsert = $pdo->prepare(
        'INSERT INTO recibos (
            valery_uid, origen_modulo, tipo_documento, categoria_operacion,
            tiene_servicios, tiene_productos, correlativo_valery, numero_documento,
            numero_recibo_caja, tipo_doc_relacionado, numero_doc_relacionado,
            fecha_emision, hora_emision, fecha_hora_emision,
            cliente_codigo, cliente_nombre, cliente_rif, cliente_telefono, cliente_direccion,
            moneda_codigo, moneda_simbolo, tasa_cambio,
            subtotal, descuento, impuesto, total_operacion, total_cancelado, vuelto,
            forma_pago_resumen, concepto, vendedor_codigo, usuario_codigo, estacion, estatus
        ) VALUES (
            :valery_uid, :origen_modulo, :tipo_documento, :categoria_operacion,
            :tiene_servicios, :tiene_productos, :correlativo_valery, :numero_documento,
            :numero_recibo_caja, :tipo_doc_relacionado, :numero_doc_relacionado,
            :fecha_emision, :hora_emision, :fecha_hora_emision,
            :cliente_codigo, :cliente_nombre, :cliente_rif, :cliente_telefono, :cliente_direccion,
            :moneda_codigo, :moneda_simbolo, :tasa_cambio,
            :subtotal, :descuento, :impuesto, :total_operacion, :total_cancelado, :vuelto,
            :forma_pago_resumen, :concepto, :vendedor_codigo, :usuario_codigo, :estacion, :estatus
        )
        ON DUPLICATE KEY UPDATE
            origen_modulo = VALUES(origen_modulo),
            tipo_documento = VALUES(tipo_documento),
            categoria_operacion = VALUES(categoria_operacion),
            tiene_servicios = VALUES(tiene_servicios),
            tiene_productos = VALUES(tiene_productos),
            correlativo_valery = VALUES(correlativo_valery),
            numero_documento = VALUES(numero_documento),
            numero_recibo_caja = VALUES(numero_recibo_caja),
            tipo_doc_relacionado = VALUES(tipo_doc_relacionado),
            numero_doc_relacionado = VALUES(numero_doc_relacionado),
            fecha_emision = VALUES(fecha_emision),
            hora_emision = VALUES(hora_emision),
            fecha_hora_emision = VALUES(fecha_hora_emision),
            cliente_codigo = VALUES(cliente_codigo),
            cliente_nombre = VALUES(cliente_nombre),
            cliente_rif = VALUES(cliente_rif),
            cliente_telefono = VALUES(cliente_telefono),
            cliente_direccion = VALUES(cliente_direccion),
            moneda_codigo = VALUES(moneda_codigo),
            moneda_simbolo = VALUES(moneda_simbolo),
            tasa_cambio = VALUES(tasa_cambio),
            subtotal = VALUES(subtotal),
            descuento = VALUES(descuento),
            impuesto = VALUES(impuesto),
            total_operacion = VALUES(total_operacion),
            total_cancelado = VALUES(total_cancelado),
            vuelto = VALUES(vuelto),
            forma_pago_resumen = VALUES(forma_pago_resumen),
            concepto = VALUES(concepto),
            vendedor_codigo = VALUES(vendedor_codigo),
            usuario_codigo = VALUES(usuario_codigo),
            estacion = VALUES(estacion),
            estatus = VALUES(estatus)'
    );

    $stmtDelItems = $pdo->prepare('DELETE FROM recibos_items WHERE recibo_id = ?');
    $stmtInsItem = $pdo->prepare(
        'INSERT INTO recibos_items (
            recibo_id, numero_linea, producto_codigo, producto_tipo, descripcion,
            deposito_codigo, unidad, cantidad, precio_unitario, descuento, impuesto, subtotal, servidor_codigo
        ) VALUES (
            :recibo_id, :numero_linea, :producto_codigo, :producto_tipo, :descripcion,
            :deposito_codigo, :unidad, :cantidad, :precio_unitario, :descuento, :impuesto, :subtotal, :servidor_codigo
        )'
    );

    $stmtDelPagos = $pdo->prepare('DELETE FROM recibos_pagos WHERE recibo_id = ?');
    $stmtInsPago = $pdo->prepare(
        'INSERT INTO recibos_pagos (
            recibo_id, tipo_formapago, monto, numero_referencia, banco_codigo, cuenta_bancaria, fecha_pago
        ) VALUES (
            :recibo_id, :tipo_formapago, :monto, :numero_referencia, :banco_codigo, :cuenta_bancaria, :fecha_pago
        )'
    );

    $insertados = 0;
    $actualizados = 0;

    $pdo->beginTransaction();
    try {
        foreach ($lote as $rec) {
            if (!is_array($rec) || empty($rec['valery_uid'])) {
                continue;
            }

            $uid = cortar((string) $rec['valery_uid'], 60);
            $stmtBuscar->execute([$uid]);
            $existenteId = $stmtBuscar->fetchColumn();

            $origen = in_array($rec['origen_modulo'] ?? '', ['VENTAS', 'CXC', 'CAJA'], true)
                ? $rec['origen_modulo']
                : 'VENTAS';
            $categoria = in_array($rec['categoria_operacion'] ?? '', ['SERVICIO', 'COMPRA', 'MIXTO'], true)
                ? $rec['categoria_operacion']
                : 'COMPRA';
            $estatus = ($rec['estatus'] ?? 'EMITIDA') === 'ANULADA' ? 'ANULADA' : 'EMITIDA';

            $fechaEmision = (string) ($rec['fecha_emision'] ?? date('Y-m-d'));
            $horaEmision = !empty($rec['hora_emision']) ? substr((string) $rec['hora_emision'], 0, 8) : null;
            $fechaHora = (string) ($rec['fecha_hora_emision'] ?? ($fechaEmision . ' ' . ($horaEmision ?? '00:00:00')));

            $stmtUpsert->execute([
                ':valery_uid'            => $uid,
                ':origen_modulo'         => $origen,
                ':tipo_documento'        => cortar((string) ($rec['tipo_documento'] ?? 'FAC'), 10) ?? 'FAC',
                ':categoria_operacion'   => $categoria,
                ':tiene_servicios'       => !empty($rec['tiene_servicios']) ? 1 : 0,
                ':tiene_productos'       => !empty($rec['tiene_productos']) ? 1 : 0,
                ':correlativo_valery'    => (int) ($rec['correlativo_valery'] ?? 0),
                ':numero_documento'      => cortar((string) ($rec['numero_documento'] ?? ''), 30) ?? 'S/N',
                ':numero_recibo_caja'    => cortar($rec['numero_recibo_caja'] ?? null, 30),
                ':tipo_doc_relacionado'  => cortar($rec['tipo_doc_relacionado'] ?? null, 10),
                ':numero_doc_relacionado'=> cortar($rec['numero_doc_relacionado'] ?? null, 30),
                ':fecha_emision'         => $fechaEmision,
                ':hora_emision'          => $horaEmision,
                ':fecha_hora_emision'    => $fechaHora,
                ':cliente_codigo'        => cortar($rec['cliente_codigo'] ?? null, 40),
                ':cliente_nombre'        => cortar((string) ($rec['cliente_nombre'] ?? 'CLIENTE GENERAL'), 180) ?? 'CLIENTE GENERAL',
                ':cliente_rif'           => cortar($rec['cliente_rif'] ?? null, 30),
                ':cliente_telefono'      => cortar($rec['cliente_telefono'] ?? null, 60),
                ':cliente_direccion'     => cortar($rec['cliente_direccion'] ?? null, 255),
                ':moneda_codigo'         => cortar((string) ($rec['moneda_codigo'] ?? '02'), 5) ?? '02',
                ':moneda_simbolo'        => cortar((string) ($rec['moneda_simbolo'] ?? '$'), 10) ?? '$',
                ':tasa_cambio'           => (float) ($rec['tasa_cambio'] ?? 1.0),
                ':subtotal'              => (float) ($rec['subtotal'] ?? 0.0),
                ':descuento'             => (float) ($rec['descuento'] ?? 0.0),
                ':impuesto'              => (float) ($rec['impuesto'] ?? 0.0),
                ':total_operacion'       => (float) ($rec['total_operacion'] ?? 0.0),
                ':total_cancelado'       => (float) ($rec['total_cancelado'] ?? 0.0),
                ':vuelto'                => (float) ($rec['vuelto'] ?? 0.0),
                ':forma_pago_resumen'    => cortar($rec['forma_pago_resumen'] ?? null, 150),
                ':concepto'              => isset($rec['concepto']) && trim((string) $rec['concepto']) !== ''
                    ? trim((string) $rec['concepto'])
                    : null,
                ':vendedor_codigo'       => cortar($rec['vendedor_codigo'] ?? null, 20),
                ':usuario_codigo'        => cortar($rec['usuario_codigo'] ?? null, 20),
                ':estacion'              => cortar($rec['estacion'] ?? null, 60),
                ':estatus'               => $estatus,
            ]);

            if ($existenteId !== false) {
                $reciboId = (int) $existenteId;
                $actualizados++;
            } else {
                $reciboId = (int) $pdo->lastInsertId();
                $insertados++;
            }

            $stmtDelItems->execute([$reciboId]);
            if (!empty($rec['items']) && is_array($rec['items'])) {
                $linea = 1;
                foreach ($rec['items'] as $item) {
                    $stmtInsItem->execute([
                        ':recibo_id'       => $reciboId,
                        ':numero_linea'    => (int) ($item['numero_linea'] ?? $linea),
                        ':producto_codigo' => cortar($item['producto_codigo'] ?? null, 60),
                        ':producto_tipo'   => cortar((string) ($item['producto_tipo'] ?? 'T'), 5) ?? 'T',
                        ':descripcion'     => cortar((string) ($item['descripcion'] ?? 'Concepto'), 255) ?? 'Concepto',
                        ':deposito_codigo' => cortar($item['deposito_codigo'] ?? null, 20),
                        ':unidad'          => cortar($item['unidad'] ?? null, 30),
                        ':cantidad'        => (float) ($item['cantidad'] ?? 1.0),
                        ':precio_unitario' => (float) ($item['precio_unitario'] ?? 0.0),
                        ':descuento'       => (float) ($item['descuento'] ?? 0.0),
                        ':impuesto'        => (float) ($item['impuesto'] ?? 0.0),
                        ':subtotal'        => (float) ($item['subtotal'] ?? 0.0),
                        ':servidor_codigo' => cortar($item['servidor_codigo'] ?? null, 30),
                    ]);
                    $linea++;
                }
            }

            $stmtDelPagos->execute([$reciboId]);
            if (!empty($rec['pagos']) && is_array($rec['pagos'])) {
                foreach ($rec['pagos'] as $pago) {
                    $stmtInsPago->execute([
                        ':recibo_id'         => $reciboId,
                        ':tipo_formapago'    => cortar((string) ($pago['tipo_formapago'] ?? 'OTRO'), 40) ?? 'OTRO',
                        ':monto'             => (float) ($pago['monto'] ?? 0.0),
                        ':numero_referencia' => cortar($pago['numero_referencia'] ?? null, 60),
                        ':banco_codigo'      => cortar($pago['banco_codigo'] ?? null, 20),
                        ':cuenta_bancaria'   => cortar($pago['cuenta_bancaria'] ?? null, 40),
                        ':fecha_pago'        => !empty($pago['fecha_pago']) ? substr((string) $pago['fecha_pago'], 0, 10) : null,
                    ]);
                }
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return ['recibidos' => count($lote), 'insertados' => $insertados, 'actualizados' => $actualizados];
}

function sincronizarProductos(PDO $pdo, array $lote): array
{
    $stmtBuscar = $pdo->prepare('SELECT id FROM productos_valery WHERE codigo_producto = ? LIMIT 1');

    $stmtUpsert = $pdo->prepare(
        'INSERT INTO productos_valery (
            codigo_producto, tipo_producto, nombre, nombre_corto, referencia, marca, modelo,
            departamento_codigo, departamento_nombre, unidad, moneda_codigo,
            exento_impuesto, alicuota_impuesto,
            costo_unitario, costo_calculado, costo_promedio,
            precio_maximo, precio_oferta, precio_mayor, precio_minimo,
            stock_total, estatus, fecha_creado, fecha_modificado
        ) VALUES (
            :codigo_producto, :tipo_producto, :nombre, :nombre_corto, :referencia, :marca, :modelo,
            :departamento_codigo, :departamento_nombre, :unidad, :moneda_codigo,
            :exento_impuesto, :alicuota_impuesto,
            :costo_unitario, :costo_calculado, :costo_promedio,
            :precio_maximo, :precio_oferta, :precio_mayor, :precio_minimo,
            :stock_total, :estatus, :fecha_creado, :fecha_modificado
        )
        ON DUPLICATE KEY UPDATE
            tipo_producto = VALUES(tipo_producto),
            nombre = VALUES(nombre),
            nombre_corto = VALUES(nombre_corto),
            referencia = VALUES(referencia),
            marca = VALUES(marca),
            modelo = VALUES(modelo),
            departamento_codigo = VALUES(departamento_codigo),
            departamento_nombre = VALUES(departamento_nombre),
            unidad = VALUES(unidad),
            moneda_codigo = VALUES(moneda_codigo),
            exento_impuesto = VALUES(exento_impuesto),
            alicuota_impuesto = VALUES(alicuota_impuesto),
            costo_unitario = VALUES(costo_unitario),
            costo_calculado = VALUES(costo_calculado),
            costo_promedio = VALUES(costo_promedio),
            precio_maximo = VALUES(precio_maximo),
            precio_oferta = VALUES(precio_oferta),
            precio_mayor = VALUES(precio_mayor),
            precio_minimo = VALUES(precio_minimo),
            stock_total = VALUES(stock_total),
            estatus = VALUES(estatus),
            fecha_creado = VALUES(fecha_creado),
            fecha_modificado = VALUES(fecha_modificado)'
    );

    $stmtDelDep = $pdo->prepare('DELETE FROM productos_valery_depositos WHERE codigo_producto = ?');
    $stmtInsDep = $pdo->prepare(
        'INSERT INTO productos_valery_depositos (codigo_producto, deposito_codigo, deposito_nombre, existencia_actual)
         VALUES (:codigo_producto, :deposito_codigo, :deposito_nombre, :existencia_actual)
         ON DUPLICATE KEY UPDATE
            deposito_nombre = VALUES(deposito_nombre),
            existencia_actual = VALUES(existencia_actual)'
    );

    $insertados = 0;
    $actualizados = 0;

    $pdo->beginTransaction();
    try {
        foreach ($lote as $prod) {
            if (!is_array($prod) || empty($prod['codigo_producto'])) {
                continue;
            }

            $codigo = cortar((string) $prod['codigo_producto'], 60);
            $stmtBuscar->execute([$codigo]);
            $existe = $stmtBuscar->fetchColumn() !== false;

            $tipo = in_array($prod['tipo_producto'] ?? 'T', ['T', 'S', 'C'], true)
                ? $prod['tipo_producto']
                : 'T';

            $stmtUpsert->execute([
                ':codigo_producto'     => $codigo,
                ':tipo_producto'       => $tipo,
                ':nombre'              => cortar((string) ($prod['nombre'] ?? $codigo), 255) ?? $codigo,
                ':nombre_corto'        => cortar($prod['nombre_corto'] ?? null, 120),
                ':referencia'          => cortar($prod['referencia'] ?? null, 100),
                ':marca'               => cortar($prod['marca'] ?? null, 80),
                ':modelo'              => cortar($prod['modelo'] ?? null, 80),
                ':departamento_codigo' => cortar($prod['departamento_codigo'] ?? null, 30),
                ':departamento_nombre' => cortar($prod['departamento_nombre'] ?? null, 120),
                ':unidad'              => cortar($prod['unidad'] ?? null, 40),
                ':moneda_codigo'       => cortar((string) ($prod['moneda_codigo'] ?? '02'), 5) ?? '02',
                ':exento_impuesto'     => !empty($prod['exento_impuesto']) ? 1 : 0,
                ':alicuota_impuesto'   => (float) ($prod['alicuota_impuesto'] ?? 0.0),
                ':costo_unitario'      => (float) ($prod['costo_unitario'] ?? 0.0),
                ':costo_calculado'     => (float) ($prod['costo_calculado'] ?? 0.0),
                ':costo_promedio'      => (float) ($prod['costo_promedio'] ?? 0.0),
                ':precio_maximo'       => (float) ($prod['precio_maximo'] ?? 0.0),
                ':precio_oferta'       => (float) ($prod['precio_oferta'] ?? 0.0),
                ':precio_mayor'        => (float) ($prod['precio_mayor'] ?? 0.0),
                ':precio_minimo'       => (float) ($prod['precio_minimo'] ?? 0.0),
                ':stock_total'         => (float) ($prod['stock_total'] ?? 0.0),
                ':estatus'             => cortar((string) ($prod['estatus'] ?? 'ACTIVO'), 20) ?? 'ACTIVO',
                ':fecha_creado'        => !empty($prod['fecha_creado']) ? substr((string) $prod['fecha_creado'], 0, 10) : null,
                ':fecha_modificado'    => !empty($prod['fecha_modificado']) ? substr((string) $prod['fecha_modificado'], 0, 10) : null,
            ]);

            if ($existe) {
                $actualizados++;
            } else {
                $insertados++;
            }

            $stmtDelDep->execute([$codigo]);
            if (!empty($prod['depositos']) && is_array($prod['depositos'])) {
                foreach ($prod['depositos'] as $dep) {
                    $depCod = cortar((string) ($dep['deposito_codigo'] ?? ''), 20);
                    if ($depCod === null) {
                        continue;
                    }
                    $stmtInsDep->execute([
                        ':codigo_producto'   => $codigo,
                        ':deposito_codigo'   => $depCod,
                        ':deposito_nombre'   => cortar($dep['deposito_nombre'] ?? null, 100),
                        ':existencia_actual' => (float) ($dep['existencia_actual'] ?? 0.0),
                    ]);
                }
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return ['recibidos' => count($lote), 'insertados' => $insertados, 'actualizados' => $actualizados];
}

try {
    $pdo = getDB();
    $tipo = (string) $data['tipo'];

    if ($tipo === 'recibos_lote') {
        $res = sincronizarRecibos($pdo, is_array($data['payload']) ? $data['payload'] : []);
        echo json_encode(['ok' => true] + $res);
        exit;
    }

    if ($tipo === 'productos_lote') {
        $res = sincronizarProductos($pdo, is_array($data['payload']) ? $data['payload'] : []);
        echo json_encode(['ok' => true] + $res);
        exit;
    }

    if ($tipo === 'sync_log') {
        $p = is_array($data['payload']) ? $data['payload'] : [];
        $modulo = ($p['modulo'] ?? 'RECIBOS') === 'PRODUCTOS' ? 'PRODUCTOS' : 'RECIBOS';
        $estado = ($p['estado'] ?? 'OK') === 'ERROR' ? 'ERROR' : 'OK';
        $stmt = $pdo->prepare(
            'INSERT INTO sync_logs (modulo, estado, recibidos, insertados, actualizados, mensaje)
             VALUES (:modulo, :estado, :recibidos, :insertados, :actualizados, :mensaje)'
        );
        $stmt->execute([
            ':modulo'       => $modulo,
            ':estado'       => $estado,
            ':recibidos'    => (int) ($p['recibidos'] ?? 0),
            ':insertados'   => (int) ($p['insertados'] ?? 0),
            ':actualizados' => (int) ($p['actualizados'] ?? 0),
            ':mensaje'      => cortar($p['mensaje'] ?? null, 255),
        ]);
        echo json_encode(['ok' => true, 'id_log' => (int) $pdo->lastInsertId()]);
        exit;
    }

    if ($tipo === 'ping') {
        echo json_encode(['ok' => true, 'mensaje' => 'Conexión verificada']);
        exit;
    }

    // Compatibilidad con lotes crudos de diagnóstico
    $stmt = $pdo->prepare(
        'INSERT INTO valery_sync_raw (tipo, tabla_origen, total_registros, payload)
         VALUES (:tipo, :tabla_origen, :total_registros, :payload)'
    );
    $stmt->execute([
        ':tipo'            => substr($tipo, 0, 40),
        ':tabla_origen'    => isset($data['tabla_origen']) ? substr((string) $data['tabla_origen'], 0, 80) : null,
        ':total_registros' => (int) ($data['total_registros'] ?? 0),
        ':payload'         => json_encode($data['payload'], JSON_UNESCAPED_UNICODE),
    ]);

    echo json_encode(['ok' => true, 'id_lote' => (int) $pdo->lastInsertId()]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok'    => false,
        'error' => APP_ENV === 'local' ? $e->getMessage() : 'Error interno al guardar en base de datos',
    ]);
}
