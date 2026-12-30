<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';

final class ReciboRepository
{
    public const MAPA_FORMAS_PAGO = [
        'EF' => 'Efectivo',
        'TR' => 'Transferencia',
        'TD' => 'Tarjeta Débito',
        'TC' => 'Tarjeta Crédito',
        'CH' => 'Cheque',
        'DP' => 'Depósito Bancario',
        'AN' => 'Anticipo',
        'NC' => 'Nota de Crédito',
        'CT' => 'Cesta Ticket',
        'CP' => 'Cupón',
    ];

    public const MAPA_TIPOS_DOC = [
        'FAC' => 'Factura / Recibo',
        'RDC' => 'Recibo de Caja',
        'ANT' => 'Anticipo / Abono',
        'PAG' => 'Pago a Crédito',
        'NET' => 'Nota de Entrega',
        'DEV' => 'Devolución',
        'NCR' => 'Nota de Crédito',
        'RDD' => 'Reintegro',
        'ODD' => 'Orden de Despacho',
    ];

    public static function listar(array $filtros): array
    {
        $pdo = getDB();

        $whereBase = [];
        $paramsBase = [];

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . $q . '%';
            $whereBase[] = '(numero_documento LIKE ? OR numero_recibo_caja LIKE ? OR cliente_nombre LIKE ? OR cliente_rif LIKE ? OR concepto LIKE ?)';
            array_push($paramsBase, $like, $like, $like, $like, $like);
        }

        $tipo = strtoupper(trim((string) ($filtros['tipo'] ?? '')));
        if ($tipo !== '' && $tipo !== 'ALL') {
            $whereBase[] = 'tipo_documento = ?';
            $paramsBase[] = $tipo;
        }

        $estatus = strtoupper(trim((string) ($filtros['estatus'] ?? '')));
        if (in_array($estatus, ['EMITIDA', 'ANULADA'], true)) {
            $whereBase[] = 'estatus = ?';
            $paramsBase[] = $estatus;
        }

        $desde = trim((string) ($filtros['desde'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) {
            $whereBase[] = 'fecha_emision >= ?';
            $paramsBase[] = $desde;
        }

        $hasta = trim((string) ($filtros['hasta'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) {
            $whereBase[] = 'fecha_emision <= ?';
            $paramsBase[] = $hasta;
        }

        $sqlWhereBase = $whereBase ? (' WHERE ' . implode(' AND ', $whereBase)) : '';

        // Conteo por categoría con los filtros actuales (para las pestañas Servicios / Compras / Mixtos)
        $stmtCat = $pdo->prepare(
            "SELECT categoria_operacion, COUNT(*) AS total, COALESCE(SUM(total_operacion), 0) AS monto
             FROM recibos{$sqlWhereBase}
             GROUP BY categoria_operacion"
        );
        $stmtCat->execute($paramsBase);

        $conteos = ['ALL' => 0, 'SERVICIO' => 0, 'COMPRA' => 0, 'MIXTO' => 0];
        $montos = ['ALL' => 0.0, 'SERVICIO' => 0.0, 'COMPRA' => 0.0, 'MIXTO' => 0.0];

        foreach ($stmtCat->fetchAll() as $row) {
            $cat = (string) $row['categoria_operacion'];
            $cnt = (int) $row['total'];
            $mnt = (float) $row['monto'];
            if (isset($conteos[$cat])) {
                $conteos[$cat] = $cnt;
                $montos[$cat] = $mnt;
            }
            $conteos['ALL'] += $cnt;
            $montos['ALL'] += $mnt;
        }

        // Aplicar pestaña de categoría seleccionada
        $where = $whereBase;
        $params = $paramsBase;
        $categoria = strtoupper(trim((string) ($filtros['categoria'] ?? 'ALL')));
        if (in_array($categoria, ['SERVICIO', 'COMPRA', 'MIXTO'], true)) {
            $where[] = 'categoria_operacion = ?';
            $params[] = $categoria;
        } else {
            $categoria = 'ALL';
        }

        $sqlWhere = $where ? (' WHERE ' . implode(' AND ', $where)) : '';

        $perPage = max(10, min(100, (int) ($filtros['per_page'] ?? 25)));
        $page = max(1, (int) ($filtros['page'] ?? 1));
        $total = $conteos[$categoria];
        $totalPages = max(1, (int) ceil($total / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT
                    id, origen_modulo, tipo_documento, categoria_operacion,
                    numero_documento, numero_recibo_caja,
                    tipo_doc_relacionado, numero_doc_relacionado,
                    fecha_emision, hora_emision, fecha_hora_emision,
                    cliente_nombre, cliente_rif, cliente_telefono,
                    moneda_simbolo, total_operacion, total_cancelado,
                    forma_pago_resumen, concepto, estatus
                FROM recibos{$sqlWhere}
                ORDER BY fecha_hora_emision DESC, id DESC
                LIMIT {$perPage} OFFSET {$offset}";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $stmtSync = $pdo->query(
            "SELECT ejecutado_en, recibidos FROM sync_logs
             WHERE modulo = 'RECIBOS' AND estado = 'OK'
             ORDER BY id DESC LIMIT 1"
        );
        $ultimaSync = $stmtSync ? ($stmtSync->fetch() ?: null) : null;

        return [
            'items'       => $rows,
            'conteos'     => $conteos,
            'montos'      => $montos,
            'ultima_sync' => $ultimaSync,
            'pagination'  => [
                'page'        => $page,
                'per_page'    => $perPage,
                'total'       => $total,
                'total_pages' => $totalPages,
            ],
        ];
    }

    public static function obtenerPorId(int $id): ?array
    {
        $pdo = getDB();

        $stmt = $pdo->prepare('SELECT * FROM recibos WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $recibo = $stmt->fetch();

        if (!$recibo) {
            return null;
        }

        $stmtItems = $pdo->prepare(
            'SELECT * FROM recibos_items WHERE recibo_id = ? ORDER BY numero_linea ASC, id ASC'
        );
        $stmtItems->execute([$id]);
        $recibo['items'] = $stmtItems->fetchAll();

        $stmtPagos = $pdo->prepare(
            'SELECT * FROM recibos_pagos WHERE recibo_id = ? ORDER BY id ASC'
        );
        $stmtPagos->execute([$id]);
        $recibo['pagos'] = $stmtPagos->fetchAll();

        return $recibo;
    }

    public static function nombreFormaPago(string $codigo): string
    {
        $cod = strtoupper(trim($codigo));
        return self::MAPA_FORMAS_PAGO[$cod] ?? $codigo;
    }

    public static function nombreTipoDocumento(string $codigo): string
    {
        $cod = strtoupper(trim($codigo));
        return self::MAPA_TIPOS_DOC[$cod] ?? $codigo;
    }
}
