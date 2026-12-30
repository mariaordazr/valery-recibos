<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Auth.php';

Auth::requireAuth();
$user = Auth::user();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Notas de Recibo — Valery | Caroní Computer</title>
    <link rel="stylesheet" href="css/styles.css">
</head>
<body data-page="recibos">
    <header class="topbar">
        <div class="topbar-inner">
            <div class="brand">
                <img src="img/valery-logo.png" alt="Valery" class="brand-logo">
                <div>
                    <strong class="brand-title">Visor Valery</strong>
                    <span class="brand-sub">Grupo Caroní Computer C.A</span>
                </div>
            </div>

            <nav class="nav-tabs" aria-label="Secciones de Valery">
                <a href="index.php" class="nav-tab active">Recibos</a>
                <a href="productos.php" class="nav-tab">Productos</a>
            </nav>

            <div class="topbar-right">
                <span id="sync-status" class="sync-pill">Sincronización: cargando...</span>
                <span class="user-name"><?= htmlspecialchars((string) ($user['nombre'] ?? 'Admin'), ENT_QUOTES, 'UTF-8') ?></span>
                <a href="logout.php" class="btn btn-ghost btn-sm">Salir</a>
            </div>
        </div>
    </header>

    <main class="container">
        <!-- Pestañas principales separando Servicios y Compras -->
        <section class="category-bar" role="tablist" aria-label="Agrupación de recibos">
            <button type="button" class="cat-card active" data-cat="ALL">
                <span class="cat-label">Todos los Recibos</span>
                <strong id="cnt-ALL" class="cat-count">0</strong>
                <span id="mnt-ALL" class="cat-amount">$ 0.00</span>
            </button>
            <button type="button" class="cat-card cat-servicio" data-cat="SERVICIO">
                <span class="cat-label">Servicios Técnicos</span>
                <strong id="cnt-SERVICIO" class="cat-count">0</strong>
                <span id="mnt-SERVICIO" class="cat-amount">$ 0.00</span>
            </button>
            <button type="button" class="cat-card cat-compra" data-cat="COMPRA">
                <span class="cat-label">Compras / Productos</span>
                <strong id="cnt-COMPRA" class="cat-count">0</strong>
                <span id="mnt-COMPRA" class="cat-amount">$ 0.00</span>
            </button>
            <button type="button" class="cat-card cat-mixto" data-cat="MIXTO">
                <span class="cat-label">Mixtos (Repuesto + Serv.)</span>
                <strong id="cnt-MIXTO" class="cat-count">0</strong>
                <span id="mnt-MIXTO" class="cat-amount">$ 0.00</span>
            </button>
        </section>

        <!-- Filtros y buscador -->
        <section class="card filters-card">
            <div class="filters-grid">
                <label class="field field-search">
                    <span>Buscar</span>
                    <input type="search" id="f-q" placeholder="N° recibo, cliente, RIF/cédula o concepto...">
                </label>

                <label class="field">
                    <span>Tipo documento</span>
                    <select id="f-tipo">
                        <option value="ALL">Todos</option>
                        <option value="FAC">Factura / Recibo (FAC)</option>
                        <option value="ANT">Anticipo / Abono (ANT)</option>
                        <option value="PAG">Pago a Crédito (PAG)</option>
                        <option value="NET">Nota de Entrega (NET)</option>
                        <option value="DEV">Devolución (DEV)</option>
                        <option value="NCR">Nota de Crédito (NCR)</option>
                        <option value="RDD">Reintegro (RDD)</option>
                    </select>
                </label>

                <label class="field">
                    <span>Estatus</span>
                    <select id="f-estatus">
                        <option value="">Todos</option>
                        <option value="EMITIDA">Emitidas</option>
                        <option value="ANULADA">Anuladas</option>
                    </select>
                </label>

                <label class="field">
                    <span>Desde</span>
                    <input type="date" id="f-desde">
                </label>

                <label class="field">
                    <span>Hasta</span>
                    <input type="date" id="f-hasta">
                </label>
            </div>

            <div class="quick-dates">
                <button type="button" class="chip" data-range="hoy">Hoy</button>
                <button type="button" class="chip" data-range="7d">Últimos 7 días</button>
                <button type="button" class="chip" data-range="mes">Este mes</button>
                <button type="button" class="chip chip-muted" id="btn-limpiar">Limpiar filtros</button>
            </div>
        </section>

        <!-- Listado -->
        <section class="card table-card">
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Documento</th>
                            <th>Fecha</th>
                            <th>Cliente / RIF</th>
                            <th>Grupo</th>
                            <th>Pago</th>
                            <th class="num">Total</th>
                            <th>Estatus</th>
                            <th class="num">PDF</th>
                        </tr>
                    </thead>
                    <tbody id="tbody-recibos">
                        <tr><td colspan="8" class="empty-cell">Cargando recibos...</td></tr>
                    </tbody>
                </table>
            </div>

            <div class="pagination-bar">
                <span id="pag-info" class="pag-info"></span>
                <div class="pag-controls">
                    <button type="button" id="btn-prev" class="btn btn-ghost btn-sm">Anterior</button>
                    <button type="button" id="btn-next" class="btn btn-ghost btn-sm">Siguiente</button>
                </div>
            </div>
        </section>
    </main>

    <!-- Modal Visor PDF -->
    <dialog id="modal-pdf" class="pdf-dialog">
        <div class="pdf-dialog-header">
            <strong id="modal-pdf-titulo">Nota de Recibo</strong>
            <div class="pdf-dialog-actions">
                <a id="modal-pdf-nueva" href="#" target="_blank" rel="noopener" class="btn btn-ghost btn-sm">Nueva pestaña</a>
                <a id="modal-pdf-descargar" href="#" class="btn btn-primary btn-sm">Descargar PDF</a>
                <button type="button" id="modal-pdf-cerrar" class="btn btn-ghost btn-sm">Cerrar</button>
            </div>
        </div>
        <iframe id="modal-pdf-iframe" title="Vista previa de nota de recibo en PDF"></iframe>
    </dialog>

    <script src="js/app.js?v=2"></script>

</body>
</html>
