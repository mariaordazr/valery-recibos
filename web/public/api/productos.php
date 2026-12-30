<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__, 2) . '/src/Auth.php';
require_once dirname(__DIR__, 2) . '/src/ProductoRepository.php';

Auth::requireAuth(true);

try {
    $data = ProductoRepository::listar($_GET);
    echo json_encode(['ok' => true] + $data, JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok'    => false,
        'error' => APP_ENV === 'local' ? $e->getMessage() : 'Error al consultar productos',
    ]);
}
