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
    <title>Productos Valery | Caroní Computer</title>
    <link rel="stylesheet" href="css/styles.css">
</head>
<body data-page="productos">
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
                <a href="index.php" class="nav-tab">Recibos</a>
                <a href="productos.php" class="nav-tab active">Productos</a>
            </nav>

            <div class="topbar-right">
                <span id="sync-status" class="sync-pill">Sincronización: cargando...</span>
                <span class="user-name"><?= htmlspecialchars((string) ($user['nombre'] ?? 'Admin'), ENT_QUOTES, 'UTF-8') ?></span>
                <a href="logout.php" class="btn btn-ghost btn-sm">Salir</a>
            </div>
        </div>
    </header>

    <main class="container">
        <section class="category-bar">
            <div class="cat-card">
                <span class="cat-label">Total Registrados</span>
                <strong id="p-total" class="cat-count">0</strong>
            </div>
            <div class="cat-card cat-compra">
                <span class="cat-label">Productos Terminados</span>
                <strong id="p-terminados" class="cat-count">0</strong>
            </div>
            <div class="cat-card cat-servicio">
                <span class="cat-label">Servicios</span>
                <strong id="p-servicios" class="cat-count">0</strong>
            </div>
            <div class="cat-card cat-mixto">
                <span class="cat-label">Terminados con Stock</span>
                <strong id="p-con-stock" class="cat-count">0</strong>
            </div>
        </section>

        <section class="card filters-card">
            <div class="filters-grid">
                <label class="field field-search">
                    <span>Buscar</span>
                    <input type="search" id="p-q" placeholder="Código, nombre, marca, modelo o referencia...">
                </label>

                <label class="field">
                    <span>Tipo</span>
                    <select id="p-tipo">
                        <option value="">Todos</option>
                        <option value="T">Productos Terminados</option>
                        <option value="S">Servicios</option>
                        <option value="C">Compuestos</option>
                    </select>
                </label>

                <label class="field">
                    <span>Departamento</span>
                    <select id="p-depto">
                        <option value="">Todos</option>
                    </select>
                </label>

                <label class="field">
                    <span>Stock</span>
                    <select id="p-stock">
                        <option value="">Todos</option>
                        <option value="con">Con existencia</option>
                        <option value="sin">Sin existencia (0)</option>
                    </select>
                </label>

                <label class="field">
                    <span>Estatus</span>
                    <select id="p-estatus">
                        <option value="">Todos</option>
                        <option value="ACTIVO">Activos</option>
                        <option value="INACTIVO">Inactivos</option>
                    </select>
                </label>
            </div>
        </section>

        <section class="card table-card">
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Código</th>
                            <th>Producto / Detalles</th>
                            <th>Tipo</th>
                            <th>Departamento</th>
                            <th>Stock / Depósitos</th>
                            <th class="num">Costos (Unit / Prom)</th>
                            <th class="num">Precios (Máx / Ofer / May / Mín)</th>
                            <th>Estatus</th>
                        </tr>
                    </thead>
                    <tbody id="tbody-productos">
                        <tr><td colspan="8" class="empty-cell">Cargando productos...</td></tr>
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

    <script src="js/app.js?v=2"></script>

</body>
</html>
