<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__, 2) . '/config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
    exit;
}

// Leer header Authorization (compatible con Apache / cPanel / CGI)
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

try {
    $pdo = getDB();
    $stmt = $pdo->prepare(
        'INSERT INTO valery_sync_raw (tipo, tabla_origen, total_registros, payload)
         VALUES (:tipo, :tabla_origen, :total_registros, :payload)'
    );

    $payloadJson = json_encode($data['payload'], JSON_UNESCAPED_UNICODE);

    $stmt->execute([
        ':tipo'            => substr((string) $data['tipo'], 0, 40),
        ':tabla_origen'    => isset($data['tabla_origen']) ? substr((string) $data['tabla_origen'], 0, 80) : null,
        ':total_registros' => (int) ($data['total_registros'] ?? 0),
        ':payload'         => $payloadJson,
    ]);

    echo json_encode([
        'ok' => true,
        'id_lote' => (int) $pdo->lastInsertId(),
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Error al guardar en base de datos']);
}
