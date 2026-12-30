<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';

final class ProductoRepository
{
    public static function listar(array $filtros): array
    {
        $pdo = getDB();

        $where = [];
        $params = [];

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . $q . '%';
            $where[] = '(codigo_producto LIKE ? OR nombre LIKE ? OR referencia LIKE ? OR marca LIKE ? OR modelo LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like);
        }

        $tipo = strtoupper(trim((string) ($filtros['tipo'] ?? '')));
        if (in_array($tipo, ['T', 'S', 'C'], true)) {
            $where[] = 'tipo_producto = ?';
            $params[] = $tipo;
        }

        $depto = trim((string) ($filtros['departamento'] ?? ''));
        if ($depto !== '') {
            $where[] = 'departamento_codigo = ?';
            $params[] = $depto;
        }

        $stock = strtolower(trim((string) ($filtros['stock'] ?? '')));
        if ($stock === 'con') {
            $where[] = 'stock_total > 0';
        } elseif ($stock === 'sin') {
            $where[] = 'stock_total <= 0';
        }

        $estatus = strtoupper(trim((string) ($filtros['estatus'] ?? '')));
        if (in_array($estatus, ['ACTIVO', 'INACTIVO'], true)) {
            $where[] = 'estatus = ?';
            $params[] = $estatus;
        }

        $sqlWhere = $where ? (' WHERE ' . implode(' AND ', $where)) : '';

        $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM productos_valery{$sqlWhere}");
        $stmtCount->execute($params);
        $total = (int) $stmtCount->fetchColumn();

        $perPage = max(10, min(100, (int) ($filtros['per_page'] ?? 30)));
        $page = max(1, (int) ($filtros['page'] ?? 1));
        $totalPages = max(1, (int) ceil($total / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT
                    id, codigo_producto, tipo_producto, nombre, nombre_corto,
                    referencia, marca, modelo, departamento_codigo, departamento_nombre,
                    unidad, moneda_codigo, exento_impuesto, alicuota_impuesto,
                    costo_unitario, costo_calculado, costo_promedio,
                    precio_maximo, precio_oferta, precio_mayor, precio_minimo,
                    stock_total, estatus, fecha_modificado
                FROM productos_valery{$sqlWhere}
                ORDER BY nombre ASC
                LIMIT {$perPage} OFFSET {$offset}";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $items = $stmt->fetchAll();

        // Cargar existencias por depósito de la página actual en una sola consulta
        if ($items) {
            $codigos = array_column($items, 'codigo_producto');
            $placeholders = implode(',', array_fill(0, count($codigos), '?'));
            $stmtDep = $pdo->prepare(
                "SELECT codigo_producto, deposito_codigo, deposito_nombre, existencia_actual
                 FROM productos_valery_depositos
                 WHERE codigo_producto IN ({$placeholders})
                 ORDER BY deposito_codigo ASC"
            );
            $stmtDep->execute($codigos);

            $depMap = [];
            foreach ($stmtDep->fetchAll() as $d) {
                $depMap[$d['codigo_producto']][] = $d;
            }
            foreach ($items as &$item) {
                $item['depositos'] = $depMap[$item['codigo_producto']] ?? [];
            }
            unset($item);
        }

        // Resumen global del catálogo
        $stmtRes = $pdo->query(
            "SELECT
                COUNT(*) AS total_general,
                SUM(tipo_producto = 'T') AS terminados,
                SUM(tipo_producto = 'S') AS servicios,
                SUM(tipo_producto = 'C') AS compuestos,
                SUM(tipo_producto = 'T' AND stock_total > 0) AS con_stock
             FROM productos_valery"
        );
        $resumen = $stmtRes ? ($stmtRes->fetch() ?: []) : [];

        // Departamentos disponibles para el selector
        $stmtDeptos = $pdo->query(
            "SELECT DISTINCT departamento_codigo, COALESCE(NULLIF(departamento_nombre, ''), departamento_codigo) AS nombre
             FROM productos_valery
             WHERE departamento_codigo IS NOT NULL AND departamento_codigo <> ''
             ORDER BY nombre ASC"
        );
        $departamentos = $stmtDeptos ? $stmtDeptos->fetchAll() : [];

        $stmtSync = $pdo->query(
            "SELECT ejecutado_en, recibidos FROM sync_logs
             WHERE modulo = 'PRODUCTOS' AND estado = 'OK'
             ORDER BY id DESC LIMIT 1"
        );
        $ultimaSync = $stmtSync ? ($stmtSync->fetch() ?: null) : null;

        return [
            'items'         => $items,
            'resumen'       => $resumen,
            'departamentos' => $departamentos,
            'ultima_sync'   => $ultimaSync,
            'pagination'    => [
                'page'        => $page,
                'per_page'    => $perPage,
                'total'       => $total,
                'total_pages' => $totalPages,
            ],
        ];
    }
}
