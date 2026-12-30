(() => {
    const pageType = document.body.dataset.page;
    const esc = (str) => String(str ?? '').replace(/[&<>"']/g, (c) => ({
        '&': '&', '<': '<', '>': '>', '"': '"', "'": '''
    }[c]));

    const fmtMoney = (val, sym = '$') =>
        `${sym} ${Number(val || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

    const fmtDate = (iso) => {
        if (!iso) return '—';
        const d = new Date(iso.replace(' ', 'T'));
        if (Number.isNaN(d.getTime())) return iso;
        return d.toLocaleString('es-VE', {
            day: '2-digit', month: '2-digit', year: 'numeric',
            hour: '2-digit', minute: '2-digit'
        });
    };

    const debounce = (fn, ms = 300) => {
        let timer;
        return (...args) => {
            clearTimeout(timer);
            timer = setTimeout(() => fn(...args), ms);
        };
    };

    const setSyncLabel = (syncObj) => {
        const el = document.getElementById('sync-status');
        if (!el) return;
        if (!syncObj || !syncObj.ejecutado_en) {
            el.textContent = 'Sin sincronización registrada';
            return;
        }
        el.textContent = `Última sync: ${fmtDate(syncObj.ejecutado_en)}`;
    };

    if (pageType === 'recibos') {
        initRecibos();
    } else if (pageType === 'productos') {
        initProductos();
    }

    function initRecibos() {
        const state = {
            categoria: 'ALL',
            q: '',
            tipo: 'ALL',
            estatus: '',
            desde: '',
            hasta: '',
            page: 1,
        };

        const tbody = document.getElementById('tbody-recibos');
        const pagInfo = document.getElementById('pag-info');
        const btnPrev = document.getElementById('btn-prev');
        const btnNext = document.getElementById('btn-next');
        const modal = document.getElementById('modal-pdf');
        const iframe = document.getElementById('modal-pdf-iframe');

        const fQ = document.getElementById('f-q');
        const fTipo = document.getElementById('f-tipo');
        const fEstatus = document.getElementById('f-estatus');
        const fDesde = document.getElementById('f-desde');
        const fHasta = document.getElementById('f-hasta');

        async function cargar() {
            tbody.innerHTML = '<tr><td colspan="8" class="empty-cell">Consultando recibos...</td></tr>';
            const qs = new URLSearchParams({
                categoria: state.categoria,
                q: state.q,
                tipo: state.tipo,
                estatus: state.estatus,
                desde: state.desde,
                hasta: state.hasta,
                page: String(state.page),
            });

            try {
                const res = await fetch(`api/recibos.php?${qs.toString()}`);
                if (res.status === 401) {
                    window.location.href = 'login.php';
                    return;
                }
                const data = await res.json();
                if (!data.ok) throw new Error(data.error || 'Error de consulta');

                setSyncLabel(data.ultima_sync);

                ['ALL', 'SERVICIO', 'COMPRA', 'MIXTO'].forEach((k) => {
                    document.getElementById(`cnt-${k}`).textContent = Number(data.conteos[k] || 0).toLocaleString('es-VE');
                    document.getElementById(`mnt-${k}`).textContent = fmtMoney(data.montos[k] || 0);
                });

                if (!data.items.length) {
                    tbody.innerHTML = '<tr><td colspan="8" class="empty-cell">No se encontraron recibos con esos filtros.</td></tr>';
                } else {
                    tbody.innerHTML = data.items.map((r) => {
                        const catClass = r.categoria_operacion === 'SERVICIO'
                            ? 'badge-servicio'
                            : (r.categoria_operacion === 'MIXTO' ? 'badge-mixto' : 'badge-compra');
                        const catText = r.categoria_operacion === 'SERVICIO'
                            ? 'Servicio'
                            : (r.categoria_operacion === 'MIXTO' ? 'Mixto' : 'Compra');
                        const estClass = r.estatus === 'ANULADA' ? 'badge-anulada' : 'badge-ok';
                        const rdcSub = r.numero_recibo_caja ? `<span class="subtext">Caja RDC: ${esc(r.numero_recibo_caja)}</span>` : '';
                        const conceptSub = r.concepto ? `<span class="subtext">${esc(r.concepto.slice(0, 60))}</span>` : '';

                        return `
                            <tr>
                                <td>
                                    <strong>${esc(r.tipo_documento)}-${esc(r.numero_documento)}</strong>
                                    ${rdcSub}
                                </td>
                                <td>${esc(fmtDate(r.fecha_hora_emision))}</td>
                                <td>
                                    <strong>${esc(r.cliente_nombre)}</strong>
                                    <span class="subtext">${esc(r.cliente_rif || 'Sin RIF')} ${r.cliente_telefono ? '· ' + esc(r.cliente_telefono) : ''}</span>
                                    ${conceptSub}
                                </td>
                                <td><span class="badge ${catClass}">${catText}</span></td>
                                <td>${esc(r.forma_pago_resumen || '—')}</td>
                                <td class="num"><strong>${esc(fmtMoney(r.total_operacion, r.moneda_simbolo || '$'))}</strong></td>
                                <td><span class="badge ${estClass}">${esc(r.estatus)}</span></td>
                                <td>
                                    <div class="actions-cell">
                                        <button type="button" class="btn btn-primary btn-sm btn-ver-pdf"
                                            data-id="${r.id}"
                                            data-label="${esc(r.tipo_documento)}-${esc(r.numero_documento)}">Ver PDF</button>
                                        <a href="pdf.php?id=${r.id}&download=1" class="btn btn-ghost btn-sm" title="Descargar PDF">↓</a>
                                    </div>
                                </td>
                            </tr>
                        `;
                    }).join('');
                }

                const p = data.pagination;
                pagInfo.textContent = `Página ${p.page} de ${p.total_pages} (${p.total} registros)`;
                btnPrev.disabled = p.page <= 1;
                btnNext.disabled = p.page >= p.total_pages;
            } catch (err) {
                tbody.innerHTML = `<tr><td colspan="8" class="empty-cell">Error: ${esc(err.message)}</td></tr>`;
            }
        }

        document.querySelectorAll('.cat-card[data-cat]').forEach((btn) => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('.cat-card[data-cat]').forEach((b) => b.classList.remove('active'));
                btn.classList.add('active');
                state.categoria = btn.dataset.cat;
                state.page = 1;
                cargar();
            });
        });

        fQ.addEventListener('input', debounce(() => {
            state.q = fQ.value.trim();
            state.page = 1;
            cargar();
        }));

        [fTipo, fEstatus, fDesde, fHasta].forEach((el) => {
            el.addEventListener('change', () => {
                state.tipo = fTipo.value;
                state.estatus = fEstatus.value;
                state.desde = fDesde.value;
                state.hasta = fHasta.value;
                state.page = 1;
                cargar();
            });
        });

        const toIso = (d) => d.toISOString().slice(0, 10);
        document.querySelectorAll('.chip[data-range]').forEach((chip) => {
            chip.addEventListener('click', () => {
                const hoy = new Date();
                let inicio = new Date(hoy);
                if (chip.dataset.range === '7d') inicio.setDate(hoy.getDate() - 7);
                if (chip.dataset.range === 'mes') inicio = new Date(hoy.getFullYear(), hoy.getMonth(), 1);
                fDesde.value = toIso(inicio);
                fHasta.value = toIso(hoy);
                state.desde = fDesde.value;
                state.hasta = fHasta.value;
                state.page = 1;
                cargar();
            });
        });

        document.getElementById('btn-limpiar').addEventListener('click', () => {
            fQ.value = '';
            fTipo.value = 'ALL';
            fEstatus.value = '';
            fDesde.value = '';
            fHasta.value = '';
            Object.assign(state, { q: '', tipo: 'ALL', estatus: '', desde: '', hasta: '', page: 1 });
            cargar();
        });

        btnPrev.addEventListener('click', () => { if (state.page > 1) { state.page--; cargar(); } });
        btnNext.addEventListener('click', () => { state.page++; cargar(); });

        tbody.addEventListener('click', (ev) => {
            const btn = ev.target.closest('.btn-ver-pdf');
            if (!btn) return;
            const url = `pdf.php?id=${encodeURIComponent(btn.dataset.id)}`;
            if (window.innerWidth < 768 || !modal.showModal) {
                window.open(url, '_blank', 'noopener');
                return;
            }
            document.getElementById('modal-pdf-titulo').textContent = `Nota de Recibo ${btn.dataset.label}`;
            document.getElementById('modal-pdf-descargar').href = `${url}&download=1`;
            document.getElementById('modal-pdf-nueva').href = url;
            iframe.src = url;
            modal.showModal();
        });

        document.getElementById('modal-pdf-cerrar').addEventListener('click', () => {
            iframe.src = 'about:blank';
            modal.close();
        });

        cargar();
    }

    function initProductos() {
        const state = { q: '', tipo: '', departamento: '', stock: '', estatus: '', page: 1 };
        let deptosCargados = false;

        const tbody = document.getElementById('tbody-productos');
        const pagInfo = document.getElementById('pag-info');
        const btnPrev = document.getElementById('btn-prev');
        const btnNext = document.getElementById('btn-next');

        const pQ = document.getElementById('p-q');
        const pTipo = document.getElementById('p-tipo');
        const pDepto = document.getElementById('p-depto');
        const pStock = document.getElementById('p-stock');
        const pEstatus = document.getElementById('p-estatus');

        async function cargar() {
            tbody.innerHTML = '<tr><td colspan="8" class="empty-cell">Consultando catálogo de Valery...</td></tr>';
            const qs = new URLSearchParams({
                q: state.q,
                tipo: state.tipo,
                departamento: state.departamento,
                stock: state.stock,
                estatus: state.estatus,
                page: String(state.page),
            });

            try {
                const res = await fetch(`api/productos.php?${qs.toString()}`);
                if (res.status === 401) {
                    window.location.href = 'login.php';
                    return;
                }
                const data = await res.json();
                if (!data.ok) throw new Error(data.error || 'Error de consulta');

                setSyncLabel(data.ultima_sync);

                const r = data.resumen || {};
                document.getElementById('p-total').textContent = Number(r.total_general || 0).toLocaleString('es-VE');
                document.getElementById('p-terminados').textContent = Number(r.terminados || 0).toLocaleString('es-VE');
                document.getElementById('p-servicios').textContent = Number(r.servicios || 0).toLocaleString('es-VE');
                document.getElementById('p-con-stock').textContent = Number(r.con_stock || 0).toLocaleString('es-VE');

                if (!deptosCargados && Array.isArray(data.departamentos)) {
                    data.departamentos.forEach((d) => {
                        const opt = document.createElement('option');
                        opt.value = d.departamento_codigo;
                        opt.textContent = d.nombre;
                        pDepto.appendChild(opt);
                    });
                    deptosCargados = true;
                }

                if (!data.items.length) {
                    tbody.innerHTML = '<tr><td colspan="8" class="empty-cell">No se encontraron productos con esos filtros.</td></tr>';
                } else {
                    tbody.innerHTML = data.items.map((p) => {
                        const tipoBadge = p.tipo_producto === 'S'
                            ? '<span class="badge badge-servicio">Servicio</span>'
                            : (p.tipo_producto === 'C'
                                ? '<span class="badge badge-mixto">Compuesto</span>'
                                : '<span class="badge badge-compra">Producto</span>');

                        const meta = [p.marca, p.modelo, p.referencia].filter(Boolean).join(' · ');
                        const depsHtml = (p.depositos || [])
                            .map((d) => `<span class="dep-chip">${esc(d.deposito_nombre || d.deposito_codigo)}: ${Number(d.existencia_actual)}</span>`)
                            .join('');

                        const stockHtml = p.tipo_producto === 'S'
                            ? '<span class="subtext">N/A (Servicio)</span>'
                            : `<strong>${Number(p.stock_total)}</strong> ${esc(p.unidad || '')}<div>${depsHtml}</div>`;

                        return `
                            <tr>
                                <td><strong>${esc(p.codigo_producto)}</strong></td>
                                <td>
                                    <strong>${esc(p.nombre)}</strong>
                                    ${meta ? `<span class="subtext">${esc(meta)}</span>` : ''}
                                </td>
                                <td>${tipoBadge}</td>
                                <td>${esc(p.departamento_nombre || p.departamento_codigo || '—')}</td>
                                <td>${stockHtml}</td>
                                <td class="num">
                                    <span>Unit: ${esc(fmtMoney(p.costo_unitario))}</span>
                                    <span class="subtext">Prom: ${esc(fmtMoney(p.costo_promedio))}</span>
                                </td>
                                <td class="num">
                                    <strong>Máx: ${esc(fmtMoney(p.precio_maximo))}</strong>
                                    <span class="subtext">Ofer: ${esc(fmtMoney(p.precio_oferta))} · May: ${esc(fmtMoney(p.precio_mayor))} · Mín: ${esc(fmtMoney(p.precio_minimo))}</span>
                                </td>
                                <td><span class="badge ${p.estatus === 'ACTIVO' ? 'badge-ok' : 'badge-neutral'}">${esc(p.estatus)}</span></td>
                            </tr>
                        `;
                    }).join('');
                }

                const pag = data.pagination;
                pagInfo.textContent = `Página ${pag.page} de ${pag.total_pages} (${pag.total} registros)`;
                btnPrev.disabled = pag.page <= 1;
                btnNext.disabled = pag.page >= pag.total_pages;
            } catch (err) {
                tbody.innerHTML = `<tr><td colspan="8" class="empty-cell">Error: ${esc(err.message)}</td></tr>`;
            }
        }

        pQ.addEventListener('input', debounce(() => { state.q = pQ.value.trim(); state.page = 1; cargar(); }));
        [pTipo, pDepto, pStock, pEstatus].forEach((el) => {
            el.addEventListener('change', () => {
                state.tipo = pTipo.value;
                state.departamento = pDepto.value;
                state.stock = pStock.value;
                state.estatus = pEstatus.value;
                state.page = 1;
                cargar();
            });
        });

        btnPrev.addEventListener('click', () => { if (state.page > 1) { state.page--; cargar(); } });
        btnNext.addEventListener('click', () => { state.page++; cargar(); });

        cargar();
    }
})();
