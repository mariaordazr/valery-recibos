<?php

declare(strict_types=1);

$esc = static fn ($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
$simbolo = (string) ($recibo['moneda_simbolo'] ?? '$');
$fmt = static fn ($n): string => $simbolo . ' ' . number_format((float) $n, 2, '.', ',');

$tipoNombre = ReciboRepository::nombreTipoDocumento((string) $recibo['tipo_documento']);
$catLabel = match ($recibo['categoria_operacion']) {
    'SERVICIO' => 'SERVICIO TÉCNICO',
    'MIXTO'    => 'COMPRA + SERVICIO',
    default    => 'COMPRA / PRODUCTOS',
};
$fechaFmt = date('d/m/Y h:i A', strtotime((string) $recibo['fecha_hora_emision']));
$esServicio = in_array($recibo['categoria_operacion'], ['SERVICIO', 'MIXTO'], true);
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<style>
    @page { margin: 16mm 14mm; }
    body {
        font-family: "DejaVu Sans", Arial, sans-serif;
        font-size: 9.5pt;
        color: #1f2937;
        line-height: 1.4;
        margin: 0;
    }
    .watermark {
        position: fixed;
        top: 38%;
        left: 15%;
        width: 70%;
        text-align: center;
        font-size: 56pt;
        font-weight: bold;
        color: rgba(220, 38, 38, 0.16);
        transform: rotate(-28deg);
        z-index: 999;
    }
    table { width: 100%; border-collapse: collapse; }
    .header-table td { vertical-align: top; }
    .company-name { font-size: 13pt; font-weight: bold; color: #0b4f8a; margin: 0 0 3px; }
    .company-meta { font-size: 8.5pt; color: #4b5563; margin: 0; }
    .doc-box {
        border: 1.5px solid #0062A8;
        border-radius: 6px;
        padding: 8px 10px;
        text-align: right;
        background: #f4f9fd;
    }
    .doc-title { font-size: 11pt; font-weight: bold; color: #0062A8; margin: 0; text-transform: uppercase; }
    .doc-num { font-size: 12pt; font-weight: bold; color: #111827; margin: 3px 0; }
    .doc-sub { font-size: 8pt; color: #4b5563; margin: 1px 0; }
    .pill {
        display: inline-block;
        padding: 2px 7px;
        border-radius: 10px;
        font-size: 7.5pt;
        font-weight: bold;
        margin-top: 4px;
    }
    .pill-servicio { background: #dbeafe; color: #1e40af; }
    .pill-compra { background: #dcfce7; color: #166534; }
    .pill-mixto { background: #f3e8ff; color: #6b21a8; }
    .pill-anulada { background: #fee2e2; color: #991b1b; }
    .divider { border: 0; border-top: 1.5px solid #e5e7eb; margin: 12px 0; }
    .box {
        border: 1px solid #d1d5db;
        border-radius: 5px;
        padding: 9px 11px;
        margin-bottom: 12px;
        background: #fafafa;
    }
    .section-title {
        font-size: 8.5pt;
        font-weight: bold;
        color: #0062A8;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        margin: 0 0 6px;
    }
    .info-grid td { padding: 2px 4px; font-size: 9pt; vertical-align: top; }
    .label { font-weight: bold; color: #374151; width: 14%; }
    .items-table { margin-bottom: 12px; }
    .items-table th {
        background: #0062A8;
        color: #ffffff;
        font-size: 8.5pt;
        padding: 6px 7px;
        text-align: left;
        border: 1px solid #0062A8;
    }
    .items-table td {
        padding: 6px 7px;
        border: 1px solid #e5e7eb;
        font-size: 8.8pt;
        vertical-align: top;
    }
    .items-table tbody tr:nth-child(even) { background: #f9fafb; }
    .num { text-align: right; white-space: nowrap; }
    .center { text-align: center; }
    .tag-tipo {
        font-size: 7pt;
        padding: 1px 5px;
        border-radius: 4px;
        background: #e5e7eb;
        color: #374151;
    }
    .totals-wrap { margin-top: 4px; }
    .totals-table td { padding: 4px 7px; font-size: 9pt; }
    .totals-table .grand-total td {
        background: #0062A8;
        color: #ffffff;
        font-weight: bold;
        font-size: 10.5pt;
        padding: 7px;
    }
    .pagos-table th {
        background: #f3f4f6;
        color: #374151;
        font-size: 8pt;
        padding: 4px 6px;
        border: 1px solid #d1d5db;
        text-align: left;
    }
    .pagos-table td {
        font-size: 8.3pt;
        padding: 4px 6px;
        border: 1px solid #e5e7eb;
    }
    .legal-box {
        margin-top: 14px;
        border: 1px solid #d1d5db;
        border-left: 3px solid #0062A8;
        padding: 8px 10px;
        font-size: 7.5pt;
        color: #4b5563;
        background: #f9fafb;
    }
    .legal-box p { margin: 0 0 4px; }
    .legal-box p:last-child { margin-bottom: 0; }
    .sign-table { margin-top: 26px; }
    .sign-line {
        border-top: 1px solid #6b7280;
        width: 80%;
        margin: 0 auto 4px;
    }
    .footer-note {
        margin-top: 14px;
        font-size: 7.5pt;
        color: #6b7280;
        text-align: center;
        border-top: 1px solid #e5e7eb;
        padding-top: 6px;
    }
</style>
</head>
<body>

<?php if ($recibo['estatus'] === 'ANULADA'): ?>
    <div class="watermark">ANULADA</div>
<?php endif; ?>

<table class="header-table">
    <tr>
        <td style="width: 60%;">
            <?php if ($logoBase64 !== ''): ?>
                <img src="<?= $logoBase64 ?>" alt="Valery" style="height: 36px; margin-bottom: 6px;"><br>
            <?php endif; ?>
            <p class="company-name">GRUPO CARONI COMPUTER C.A</p>
            <p class="company-meta">
                <strong>RIF:</strong> J-406990280<br>
                <strong>Teléfono:</strong> 0414-3885732 / 0286-9942477<br>
                <strong>Email:</strong> info@caronicomputer.com<br>
                <strong>Dirección:</strong> Villa Icabaru, Puerto Ordaz, Bolívar, Venezuela
            </p>
        </td>
        <td style="width: 40%;">
            <div class="doc-box">
                <p class="doc-title">Nota de Recibo</p>
                <p class="doc-num"><?= $esc($recibo['tipo_documento']) ?>-<?= $esc($recibo['numero_documento']) ?></p>
                <p class="doc-sub"><strong>Tipo:</strong> <?= $esc($tipoNombre) ?></p>
                <?php if (!empty($recibo['numero_recibo_caja'])): ?>
                    <p class="doc-sub"><strong>Recibo Caja (RDC):</strong> <?= $esc($recibo['numero_recibo_caja']) ?></p>
                <?php endif; ?>
                <?php if (!empty($recibo['numero_doc_relacionado'])): ?>
                    <p class="doc-sub"><strong>Doc. Relacionado:</strong> <?= $esc($recibo['tipo_doc_relacionado']) ?>-<?= $esc($recibo['numero_doc_relacionado']) ?></p>
                <?php endif; ?>
                <p class="doc-sub"><strong>Fecha:</strong> <?= $esc($fechaFmt) ?></p>
                <?php
                    $pillClass = match ($recibo['categoria_operacion']) {
                        'SERVICIO' => 'pill-servicio',
                        'MIXTO'    => 'pill-mixto',
                        default    => 'pill-compra',
                    };
                ?>
                <span class="pill <?= $pillClass ?>"><?= $esc($catLabel) ?></span>
                <?php if ($recibo['estatus'] === 'ANULADA'): ?>
                    <span class="pill pill-anulada">ANULADA</span>
                <?php endif; ?>
            </div>
        </td>
    </tr>
</table>

<hr class="divider">

<div class="box">
    <p class="section-title">Recibimos de / Cliente</p>
    <table class="info-grid">
        <tr>
            <td class="label">Nombre:</td>
            <td style="width: 42%;"><?= $esc($recibo['cliente_nombre']) ?></td>
            <td class="label">C.I. / RIF:</td>
            <td><?= $esc($recibo['cliente_rif'] ?: $recibo['cliente_codigo'] ?: 'N/A') ?></td>
        </tr>
        <tr>
            <td class="label">Teléfono:</td>
            <td><?= $esc($recibo['cliente_telefono'] ?: 'No registrado') ?></td>
            <td class="label">Dirección:</td>
            <td><?= $esc($recibo['cliente_direccion'] ?: 'No registrada') ?></td>
        </tr>
        <?php if (!empty($recibo['concepto'])): ?>
        <tr>
            <td class="label">Concepto:</td>
            <td colspan="3"><?= $esc($recibo['concepto']) ?></td>
        </tr>
        <?php endif; ?>
    </table>
</div>

<table class="items-table">
    <thead>
        <tr>
            <th style="width: 11%;">Código</th>
            <th style="width: 47%;">Descripción</th>
            <th class="center" style="width: 10%;">Tipo</th>
            <th class="num" style="width: 8%;">Cant.</th>
            <th class="num" style="width: 12%;">P. Unit.</th>
            <th class="num" style="width: 12%;">Subtotal</th>
        </tr>
    </thead>
    <tbody>
        <?php if (!empty($recibo['items'])): ?>
            <?php foreach ($recibo['items'] as $item): ?>
                <tr>
                    <td><?= $esc($item['producto_codigo'] ?: '—') ?></td>
                    <td>
                        <?= $esc($item['descripcion']) ?>
                        <?php if (!empty($item['servidor_codigo'])): ?>
                            <br><span style="font-size: 7.5pt; color: #6b7280;">Técnico: <?= $esc($item['servidor_codigo']) ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="center">
                        <span class="tag-tipo"><?= $item['producto_tipo'] === 'S' ? 'Servicio' : 'Producto' ?></span>
                    </td>
                    <td class="num"><?= number_format((float) $item['cantidad'], 2, '.', ',') ?></td>
                    <td class="num"><?= $esc($fmt($item['precio_unitario'])) ?></td>
                    <td class="num"><?= $esc($fmt($item['subtotal'])) ?></td>
                </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr>
                <td colspan="6" class="center" style="color: #6b7280;">Sin renglones detallados en Valery.</td>
            </tr>
        <?php endif; ?>
    </tbody>
</table>

<table class="totals-wrap">
    <tr>
        <td style="width: 58%; vertical-align: top; padding-right: 12px;">
            <?php if (!empty($recibo['pagos'])): ?>
                <p class="section-title">Desglose de Pago</p>
                <table class="pagos-table">
                    <thead>
                        <tr>
                            <th>Forma de Pago</th>
                            <th>Referencia</th>
                            <th class="num">Monto</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recibo['pagos'] as $pago): ?>
                            <tr>
                                <td><?= $esc(ReciboRepository::nombreFormaPago((string) $pago['tipo_formapago'])) ?></td>
                                <td><?= $esc($pago['numero_referencia'] ?: '—') ?></td>
                                <td class="num"><?= $esc($fmt($pago['monto'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php elseif (!empty($recibo['forma_pago_resumen'])): ?>
                <p class="section-title">Forma de Pago</p>
                <p style="margin: 0; font-size: 9pt;"><?= $esc($recibo['forma_pago_resumen']) ?></p>
            <?php endif; ?>
        </td>
        <td style="width: 42%; vertical-align: top;">
            <table class="totals-table">
                <tr>
                    <td>Subtotal:</td>
                    <td class="num"><?= $esc($fmt($recibo['subtotal'])) ?></td>
                </tr>
                <?php if ((float) $recibo['descuento'] > 0): ?>
                <tr>
                    <td>Descuento:</td>
                    <td class="num">-<?= $esc($fmt($recibo['descuento'])) ?></td>
                </tr>
                <?php endif; ?>
                <?php if ((float) $recibo['impuesto'] > 0): ?>
                <tr>
                    <td>Impuesto:</td>
                    <td class="num"><?= $esc($fmt($recibo['impuesto'])) ?></td>
                </tr>
                <?php endif; ?>
                <tr class="grand-total">
                    <td>TOTAL OPERACIÓN:</td>
                    <td class="num"><?= $esc($fmt($recibo['total_operacion'])) ?></td>
                </tr>
                <?php if ((float) $recibo['total_cancelado'] > 0): ?>
                <tr>
                    <td><strong>Cancelado:</strong></td>
                    <td class="num"><strong><?= $esc($fmt($recibo['total_cancelado'])) ?></strong></td>
                </tr>
                <?php endif; ?>
                <?php if ((float) $recibo['vuelto'] > 0): ?>
                <tr>
                    <td>Vuelto:</td>
                    <td class="num"><?= $esc($fmt($recibo['vuelto'])) ?></td>
                </tr>
                <?php endif; ?>
            </table>
        </td>
    </tr>
</table>

<?php if ($esServicio): ?>
<div class="legal-box">
    <p><strong>IMPORTANTE:</strong> Su equipo es dejado en nuestro taller; luego de ser reparado, revisado y notificado al usuario, se mantendrá en nuestro depósito por un máximo de <strong>20 días hábiles</strong>. Si no es retirado después de estos 20 días, no nos hacemos responsables por el mismo. Traer la nota para retirar el equipo sin excepción. Después de 5 días de haber sido notificada la reparación el precio puede estar sujeto a cambios.</p>
    <p><strong>CONDICIÓN:</strong> Presentando el mismo síntoma o falla con el cual se recibió la primera vez (la garantía no cubre otros daños).</p>
    <p><strong>GARANTÍA:</strong> Por reballing 1 mes, por cortos eléctricos 1 mes, por sistema operativo o alguna programación 48 horas.</p>
</div>
<?php endif; ?>

<table class="sign-table">
    <tr>
        <td style="width: 50%; text-align: center;">
            <div class="sign-line"></div>
            <span style="font-size: 8.5pt;">Firma del Cliente<br><strong><?= $esc($recibo['cliente_nombre']) ?></strong></span>
        </td>
        <td style="width: 50%; text-align: center;">
            <div class="sign-line"></div>
            <span style="font-size: 8.5pt;">Recibido / Entregado por<br><strong>GRUPO CARONI COMPUTER C.A</strong></span>
        </td>
    </tr>
</table>

<p class="footer-note">
    Documento generado desde el visor Valery Administrativo — Registro <?= $esc($recibo['valery_uid']) ?> | Impreso el <?= date('d/m/Y H:i') ?>
</p>

</body>
</html>
