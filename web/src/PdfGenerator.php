<?php

declare(strict_types=1);

require_once __DIR__ . '/ReciboRepository.php';

use Dompdf\Dompdf;
use Dompdf\Options;

final class PdfGenerator
{
    public static function streamRecibo(array $recibo, bool $download = false): void
    {
        $autoload = dirname(__DIR__) . '/vendor/autoload.php';
        if (!is_readable($autoload)) {
            http_response_code(500);
            exit('Dompdf no está instalado. Ejecuta "composer install" dentro de la carpeta web/.');
        }
        require_once $autoload;

        $logoPath = dirname(__DIR__) . '/public/img/valery-logo.png';
        $logoBase64 = '';
        if (is_readable($logoPath)) {
            $raw = file_get_contents($logoPath);
            if ($raw !== false) {
                $logoBase64 = 'data:image/png;base64,' . base64_encode($raw);
            }
        }

        ob_start();
        require dirname(__DIR__) . '/templates/recibo_pdf.php';
        $html = (string) ob_get_clean();

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('letter', 'portrait');
        $dompdf->render();

        $numLimpio = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $recibo['numero_documento']);
        $tipo = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $recibo['tipo_documento']);
        $filename = "Valery_{$tipo}_{$numLimpio}.pdf";

        $dompdf->stream($filename, ['Attachment' => $download]);
    }
}
