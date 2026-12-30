<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Auth.php';
require_once dirname(__DIR__) . '/src/ReciboRepository.php';
require_once dirname(__DIR__) . '/src/PdfGenerator.php';

Auth::requireAuth();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id <= 0) {
    http_response_code(400);
    exit('ID de recibo inválido.');
}

$recibo = ReciboRepository::obtenerPorId($id);
if (!$recibo) {
    http_response_code(404);
    exit('Recibo no encontrado.');
}

$download = isset($_GET['download']) && $_GET['download'] === '1';
PdfGenerator::streamRecibo($recibo, $download);
