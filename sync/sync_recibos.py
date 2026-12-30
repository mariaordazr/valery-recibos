# -*- coding: utf-8 -*-
import argparse
import datetime
import decimal
import os
import sys
import time
from collections import defaultdict
from pathlib import Path

import fdb
import requests

BASE_DIR = Path(__file__).resolve().parent

MAPA_FORMAPAGO = {
    "EF": "Efectivo",
    "TR": "Transferencia",
    "TD": "Tarjeta Débito",
    "TC": "Tarjeta Crédito",
    "CH": "Cheque",
    "DP": "Depósito Bancario",
    "AN": "Anticipo",
    "NC": "Nota de Crédito",
    "CT": "Cesta Ticket",
    "CP": "Cupón",
}

PALABRAS_SERVICIO = (
    "REPARAC", "SERVIC", "MANTEN", "SOLDAD", "REVISION",
    "DIAGNOST", "INSTALAC", "LIMPIEZA", "CAMBIO DE", "TALLER", "TECNIC"
)


def cargar_env(ruta: Path):
    if not ruta.exists():
        return
    for linea in ruta.read_text(encoding="utf-8").splitlines():
        linea = linea.strip()
        if not linea or linea.startswith("#") or "=" not in linea:
            continue
        clave, valor = linea.split("=", 1)
        clave = clave.strip()
        valor = valor.strip().strip('"').strip("'")
        if clave and clave not in os.environ:
            os.environ[clave] = valor


def cargar_libreria_firebird():
    client_lib = os.getenv("FB_CLIENT_LIB", "").strip()
    if client_lib and os.path.exists(client_lib):
        fdb.load_api(client_lib)
        return

    dll_local = BASE_DIR / "fbclient.dll"
    if dll_local.exists():
        fdb.load_api(str(dll_local))
        return

    print("[!] No se encontró fbclient.dll local; usando librería del sistema...")


def serializar(valor):
    if valor is None:
        return None
    if hasattr(valor, "read"):
        try:
            contenido = valor.read()
            if isinstance(contenido, bytes):
                return contenido.decode("cp1252", errors="replace").strip()
            return str(contenido).strip()
        except Exception:
            return ""
    if isinstance(valor, (datetime.datetime, datetime.date, datetime.time)):
        return valor.isoformat()
    if isinstance(valor, decimal.Decimal):
        return float(valor)
    if isinstance(valor, bytes):
        return valor.decode("cp1252", errors="replace").strip()
    if isinstance(valor, str):
        return valor.strip()
    return valor


def a_float(val, default=0.0):
    try:
        return float(val) if val is not None else default
    except (TypeError, ValueError):
        return default


def conectar_firebird():
    cargar_libreria_firebird()

    host = os.getenv("FB_HOST", "localhost").strip()
    port = os.getenv("FB_PORT", "3050").strip()
    db_path = os.getenv("FB_DATABASE", "").strip()

    if not db_path:
        print("Error: falta FB_DATABASE en .env", file=sys.stderr)
        sys.exit(1)

    dsn = f"{host}:{db_path}" if port in ("", "3050") else f"{host}/{port}:{db_path}"

    con = fdb.connect(
        dsn=dsn,
        user=os.getenv("FB_USER", "SYSDBA"),
        password=os.getenv("FB_PASSWORD", "masterkey"),
        charset=os.getenv("FB_CHARSET", "WIN1252"),
    )

    tpb = bytes([
        fdb.isc_tpb_version3,
        fdb.isc_tpb_read,
        fdb.isc_tpb_read_committed,
        fdb.isc_tpb_rec_version,
        fdb.isc_tpb_nowait,
    ])
    con.begin(tpb=tpb)
    return con


def enviar_api(tipo, payload, tabla_origen=None, total_registros=0):
    url = os.getenv("SYNC_API_URL", "").strip()
    token = os.getenv("SYNC_API_TOKEN", "").strip()

    if not url or not token:
        print("Error: faltan SYNC_API_URL o SYNC_API_TOKEN en .env", file=sys.stderr)
        sys.exit(1)

    resp = requests.post(
        url,
        headers={
            "Authorization": f"Bearer {token}",
            "Content-Type": "application/json",
            "User-Agent": (
                "Mozilla/5.0 (Windows NT 10.0; Win64; x64) "
                "AppleWebKit/537.36 (KHTML, like Gecko) "
                "Chrome/122.0.0.0 Safari/537.36"
            ),
        },
        json={
            "tipo": tipo,
            "tabla_origen": tabla_origen,
            "total_registros": total_registros,
            "payload": payload,
        },
        timeout=60,
    )

    if not resp.ok:
        print(f"Error HTTP {resp.status_code}: {resp.text}", file=sys.stderr)
        sys.exit(1)

    return resp.json()


def obtener_tablas(cur):
    cur.execute("""
        SELECT TRIM(RDB$RELATION_NAME)
        FROM RDB$RELATIONS
        WHERE COALESCE(RDB$SYSTEM_FLAG, 0) = 0
          AND RDB$VIEW_BLR IS NULL
        ORDER BY 1
    """)
    return set(r[0] for r in cur.fetchall())


def obtener_columnas(cur, tabla):
    cur.execute("""
        SELECT TRIM(RDB$FIELD_NAME)
        FROM RDB$RELATION_FIELDS
        WHERE TRIM(RDB$RELATION_NAME) = ?
        ORDER BY RDB$FIELD_POSITION
    """, (tabla,))
    return set(r[0] for r in cur.fetchall())


def filas_a_dicts(cur):
    cols = [d[0].strip() for d in cur.description]
    return [
        {cols[i]: serializar(row[i]) for i in range(len(cols))}
        for row in cur.fetchall()
    ]


def seleccionar_columnas(cur, tabla, deseadas, where_sql="", order_sql=""):
    existentes = obtener_columnas(cur, tabla)
    presentes = [c for c in deseadas if c in existentes]
    if not presentes:
        return []
    cols_sql = ", ".join(f'"{c}"' for c in presentes)
    sql = f'SELECT {cols_sql} FROM "{tabla}"'
    if where_sql:
        sql += f" WHERE {where_sql}"
    if order_sql:
        sql += f" ORDER BY {order_sql}"
    cur.execute(sql)
    return filas_a_dicts(cur)


def normalizar_fecha_hora(fecha, hora):
    fecha_str = (str(fecha)[:10] if fecha else datetime.date.today().isoformat())
    hora_str = (str(hora)[:8] if hora else "00:00:00")
    if len(hora_str) < 8:
        hora_str = "00:00:00"
    return fecha_str, hora_str, f"{fecha_str} {hora_str}"


def resumen_pago_desde_montos(registro, pagos_det):
    etiquetas = []
    if pagos_det:
        for p in pagos_det:
            nombre = MAPA_FORMAPAGO.get(p["tipo_formapago"], p["tipo_formapago"])
            if nombre not in etiquetas:
                etiquetas.append(nombre)
    else:
        campos = [
            ("EFECTIVO", "Efectivo"),
            ("TRANSFERENCIA_BANCARIA", "Transferencia"),
            ("TRANSFERENCIA", "Transferencia"),
            ("TARJETA_DEBITO", "Tarjeta Débito"),
            ("TARJETA_CREDITO", "Tarjeta Crédito"),
            ("DEPOSITO_BANCARIO", "Depósito"),
            ("CHEQUE", "Cheque"),
            ("ANTICIPO", "Anticipo"),
            ("ANTICIPO_APLICADO", "Anticipo"),
            ("NOTA_CREDITO", "Nota Crédito"),
            ("CREDITO", "Crédito"),
        ]
        for col, nombre in campos:
            if a_float(registro.get(col)) > 0 and nombre not in etiquetas:
                etiquetas.append(nombre)
    return " / ".join(etiquetas) if etiquetas else None


def clasificar_por_items(items):
    tiene_servicios = any(i.get("producto_tipo") == "S" for i in items)
    tiene_productos = any(i.get("producto_tipo") != "S" for i in items)
    if tiene_servicios and tiene_productos:
        return "MIXTO", 1, 1
    if tiene_servicios:
        return "SERVICIO", 1, 0
    return "COMPRA", 0, 1


def clasificar_por_concepto(concepto, tipo_doc):
    txt = (concepto or "").upper()
    if any(p in txt for p in PALABRAS_SERVICIO):
        return "SERVICIO", 1, 0
    if tipo_doc == "ANT":
        # En Valery de Caroní Computer los anticipos suelen ser abonos de taller si no dicen venta/producto
        if any(w in txt for w in ("COMPRA", "PRODUCTO", "MERCANCIA", "EQUIPO NUEVO")):
            return "COMPRA", 0, 1
        return "SERVICIO", 1, 0
    return "COMPRA", 0, 1


def cargar_mapa_anulados(cur, tablas, tabla_estados):
    anulados = set()
    if tabla_estados not in tablas:
        return anulados
    cols = obtener_columnas(cur, tabla_estados)
    if "CORRELATIVO_PRINCIPAL" in cols and "ANULADO" in cols:
        cur.execute(
            f'SELECT "CORRELATIVO_PRINCIPAL" FROM "{tabla_estados}" WHERE "ANULADO" = \'T\''
        )
        anulados = {int(r[0]) for r in cur.fetchall() if r[0] is not None}
    return anulados


def extraer_recibos(cur):
    tablas = obtener_tablas(cur)

    # 1. Monedas
    monedas = {"01": "Bs", "02": "$"}
    if "MONEDA" in tablas:
        for m in seleccionar_columnas(cur, "MONEDA", ["CODIGO", "SIMBOLO"]):
            if m.get("CODIGO") and m.get("SIMBOLO"):
                monedas[m["CODIGO"]] = m["SIMBOLO"]

    # 2. Estados anulados
    ventas_anuladas = cargar_mapa_anulados(cur, tablas, "VENTAS_ESTADOS")
    cxc_anuladas = cargar_mapa_anulados(cur, tablas, "V3CXC_ESTADOS")

    # 3. Detalles de caja (pagos) indexados por CORRELATIVO de CAJA
    caja_det_map = defaultdict(list)
    if "CAJA_DETALLES" in tablas:
        for d in seleccionar_columnas(
            cur,
            "CAJA_DETALLES",
            [
                "CORRELATIVO_PRINCIPAL", "NUMERO_LINEA", "TIPO_FORMAPAGO", "MONTO",
                "NUMERO", "BANCO_CODIGO", "CUENTA_BANCARIA_NUMERO", "FECHA",
            ],
            order_sql='"CORRELATIVO_PRINCIPAL", "NUMERO_LINEA"',
        ):
            corr = d.get("CORRELATIVO_PRINCIPAL")
            if corr is None:
                continue
            caja_det_map[int(corr)].append({
                "tipo_formapago": d.get("TIPO_FORMAPAGO") or "OTRO",
                "monto": a_float(d.get("MONTO")),
                "numero_referencia": d.get("NUMERO"),
                "banco_codigo": d.get("BANCO_CODIGO"),
                "cuenta_bancaria": d.get("CUENTA_BANCARIA_NUMERO"),
                "fecha_pago": d.get("FECHA"),
            })

    # 4. Cabeceras de CAJA (RDC) indexadas por (MODULO, CORRELATIVO_REL)
    caja_por_rel = {}
    if "CAJA" in tablas:
        for c in seleccionar_columnas(
            cur,
            "CAJA",
            [
                "CORRELATIVO", "DOCUMENTO", "TIPO_DOCUMENTO", "CORRELATIVO_REL",
                "TIPO_DOCUMENTO_REL", "MODULO", "EFECTIVO", "CHEQUE", "TARJETA_DEBITO",
                "TARJETA_CREDITO", "DEPOSITO_BANCARIO", "TRANSFERENCIA_BANCARIA",
                "ANTICIPO", "NOTA_CREDITO", "TOTAL_OPERACION", "TOTAL_CANCELADO", "VUELTO",
                "TEMPORAL",
            ],
            where_sql="COALESCE(\"TEMPORAL\", 'F') <> 'T'",
        ):
            rel = c.get("CORRELATIVO_REL")
            mod = (c.get("MODULO") or "").upper()
            if rel is not None and mod:
                caja_por_rel[(mod, int(rel))] = c

    # 5. Renglones de VENTAS_DETALLES
    ventas_det_map = defaultdict(list)
    if "VENTAS_DETALLES" in tablas:
        for it in seleccionar_columnas(
            cur,
            "VENTAS_DETALLES",
            [
                "CORRELATIVO_PRINCIPAL", "NUMERO_LINEA", "PRODUCTO_CODIGO", "PRODUCTO_TIPO",
                "PRODUCTO_NOMBRE", "DEPOSITO_CODIGO", "UNIDAD_NOMBRE", "UNIDAD",
                "CANTIDAD", "PRECIO_UNITARIO", "TOTAL_DESCUENTO", "TOTAL_IMPUESTO",
                "TOTAL", "TOTAL_NETO", "SERVIDOR_CODIGO",
            ],
            order_sql='"CORRELATIVO_PRINCIPAL", "NUMERO_LINEA"',
        ):
            corr = it.get("CORRELATIVO_PRINCIPAL")
            if corr is None:
                continue
            ventas_det_map[int(corr)].append({
                "numero_linea": int(it.get("NUMERO_LINEA") or 1),
                "producto_codigo": it.get("PRODUCTO_CODIGO"),
                "producto_tipo": (it.get("PRODUCTO_TIPO") or "T").upper()[:1],
                "descripcion": it.get("PRODUCTO_NOMBRE") or it.get("PRODUCTO_CODIGO") or "Ítem",
                "deposito_codigo": it.get("DEPOSITO_CODIGO"),
                "unidad": it.get("UNIDAD_NOMBRE") or it.get("UNIDAD"),
                "cantidad": a_float(it.get("CANTIDAD"), 1.0),
                "precio_unitario": a_float(it.get("PRECIO_UNITARIO")),
                "descuento": a_float(it.get("TOTAL_DESCUENTO")),
                "impuesto": a_float(it.get("TOTAL_IMPUESTO")),
                "subtotal": a_float(it.get("TOTAL") if it.get("TOTAL") is not None else it.get("TOTAL_NETO")),
                "servidor_codigo": it.get("SERVIDOR_CODIGO") if it.get("SERVIDOR_CODIGO") not in (None, "", "00") else None,
            })

    recibos = []
    categoria_por_fac = {}  # DOCUMENTO -> (categoria, tiene_serv, tiene_prod)

    # 6. Extraer VENTAS (FAC, NET, DEV, ODD)
    ventas_rows = seleccionar_columnas(
        cur,
        "VENTAS",
        [
            "CORRELATIVO", "DOCUMENTO", "TIPO_DOCUMENTO",
            "CLIENTE_CODIGO", "CLIENTE_NOMBRE", "CLIENTE_RIF",
            "CLIENTE_TELEFONOS", "CLIENTE_DIRECCION",
            "MONEDA_CODIGO", "FACTOR_CAMBIO", "FECHA_EMISION", "HORA_EMISION",
            "TOTAL_NETO", "TOTAL_DESCUENTO_LINEAS", "DESCUENTO_1", "DESCUENTO_2",
            "IMPUESTO", "TOTAL_OPERACION", "TOTAL_CANCELADO", "VUELTO",
            "CONTADO", "CREDITO", "ANTICIPO", "MOTIVO_CODIGO",
            "VENDEDOR_CODIGO", "USUARIO_CODIGO", "ESTACION", "TEMPORAL",
        ],
        where_sql="COALESCE(\"TEMPORAL\", 'F') <> 'T' AND TRIM(COALESCE(\"DOCUMENTO\", '')) <> ''",
        order_sql='"CORRELATIVO" DESC',
    )

    for v in ventas_rows:
        corr = int(v["CORRELATIVO"])
        tipo_doc = (v.get("TIPO_DOCUMENTO") or "FAC").upper()
        num_doc = v.get("DOCUMENTO") or ""
        items = ventas_det_map.get(corr, [])
        categoria, t_serv, t_prod = clasificar_por_items(items)

        if tipo_doc == "FAC" and num_doc:
            categoria_por_fac[num_doc] = (categoria, t_serv, t_prod)

        caja = caja_por_rel.get(("VENTAS", corr))
        pagos = []
        num_rdc = None
        if caja:
            num_rdc = caja.get("DOCUMENTO")
            pagos = caja_det_map.get(int(caja["CORRELATIVO"]), [])
            if not pagos:
                for col, cod in (
                    ("EFECTIVO", "EF"), ("TRANSFERENCIA_BANCARIA", "TR"),
                    ("TARJETA_DEBITO", "TD"), ("TARJETA_CREDITO", "TC"),
                    ("DEPOSITO_BANCARIO", "DP"), ("CHEQUE", "CH"),
                    ("ANTICIPO", "AN"), ("NOTA_CREDITO", "NC"),
                ):
                    m = a_float(caja.get(col))
                    if m > 0:
                        pagos.append({
                            "tipo_formapago": cod,
                            "monto": m,
                            "numero_referencia": None,
                            "banco_codigo": None,
                            "cuenta_bancaria": None,
                            "fecha_pago": v.get("FECHA_EMISION"),
                        })

        fecha_e, hora_e, fecha_hora = normalizar_fecha_hora(v.get("FECHA_EMISION"), v.get("HORA_EMISION"))
        mon_cod = v.get("MONEDA_CODIGO") or "02"
        descuento = a_float(v.get("TOTAL_DESCUENTO_LINEAS")) + a_float(v.get("DESCUENTO_1")) + a_float(v.get("DESCUENTO_2"))
        forma_pago = resumen_pago_desde_montos(caja or v, pagos)

        recibos.append({
            "valery_uid": f"VENTAS-{corr}",
            "origen_modulo": "VENTAS",
            "tipo_documento": tipo_doc,
            "categoria_operacion": categoria,
            "tiene_servicios": t_serv,
            "tiene_productos": t_prod,
            "correlativo_valery": corr,
            "numero_documento": num_doc,
            "numero_recibo_caja": num_rdc,
            "tipo_doc_relacionado": None,
            "numero_doc_relacionado": None,
            "fecha_emision": fecha_e,
            "hora_emision": hora_e,
            "fecha_hora_emision": fecha_hora,
            "cliente_codigo": v.get("CLIENTE_CODIGO"),
            "cliente_nombre": v.get("CLIENTE_NOMBRE") or "CLIENTE GENERAL",
            "cliente_rif": v.get("CLIENTE_RIF"),
            "cliente_telefono": v.get("CLIENTE_TELEFONOS"),
            "cliente_direccion": v.get("CLIENTE_DIRECCION"),
            "moneda_codigo": mon_cod,
            "moneda_simbolo": monedas.get(mon_cod, "$"),
            "tasa_cambio": a_float(v.get("FACTOR_CAMBIO"), 1.0),
            "subtotal": a_float(v.get("TOTAL_NETO")),
            "descuento": descuento,
            "impuesto": a_float(v.get("IMPUESTO")),
            "total_operacion": a_float(v.get("TOTAL_OPERACION")),
            "total_cancelado": a_float(caja.get("TOTAL_CANCELADO") if caja else v.get("TOTAL_CANCELADO")),
            "vuelto": a_float(caja.get("VUELTO") if caja else v.get("VUELTO")),
            "forma_pago_resumen": forma_pago,
            "concepto": v.get("MOTIVO_CODIGO") or None,
            "vendedor_codigo": v.get("VENDEDOR_CODIGO"),
            "usuario_codigo": v.get("USUARIO_CODIGO"),
            "estacion": v.get("ESTACION"),
            "estatus": "ANULADA" if corr in ventas_anuladas else "EMITIDA",
            "items": items,
            "pagos": pagos,
        })

    # 7. Detalles y desglose de pago de V3CXC
    cxc_det_map = defaultdict(list)
    if "V3CXC_DETALLES" in tablas:
        for d in seleccionar_columnas(
            cur,
            "V3CXC_DETALLES",
            ["CORRELATIVO_PRINCIPAL", "NUMERO_LINEA", "DOCUMENTO_REL", "TIPO_DOCUMENTO_REL", "TOTAL_CANCELAR", "TOTAL"],
            order_sql='"CORRELATIVO_PRINCIPAL", "NUMERO_LINEA"',
        ):
            corr = d.get("CORRELATIVO_PRINCIPAL")
            if corr is not None:
                cxc_det_map[int(corr)].append(d)

    cxc_pago_map = {}
    if "V3CXC_DESGLOSE_PAGO" in tablas:
        for p in seleccionar_columnas(
            cur,
            "V3CXC_DESGLOSE_PAGO",
            [
                "CORRELATIVO_PRINCIPAL", "EFECTIVO", "CHEQUE", "TARJETA_DEBITO",
                "TARJETA_CREDITO", "DEPOSITO_BANCARIO", "DEPOSITO_BANCARIO_NUMERO",
                "TRANSFERENCIA", "ANTICIPO", "NOTA_CREDITO", "TOTAL_CANCELADO",
            ],
        ):
            corr = p.get("CORRELATIVO_PRINCIPAL")
            if corr is not None:
                cxc_pago_map[int(corr)] = p

    # 8. Extraer V3CXC (ANT, PAG, NCR, RDD — excluye FAC para no duplicar VENTAS)
    if "V3CXC" in tablas:
        cxc_rows = seleccionar_columnas(
            cur,
            "V3CXC",
            [
                "CORRELATIVO", "DOCUMENTO", "TIPO_DOCUMENTO",
                "CLIENTE_CODIGO", "CLIENTE_NOMBRE", "CLIENTE_RIF",
                "CLIENTE_TELEFONOS", "CLIENTE_DIRECCION",
                "MONEDA_CODIGO", "FACTOR_CAMBIO", "FECHA_EMISION", "HORA_EMISION",
                "CONCEPTO", "TOTAL_NETO", "IMPUESTO", "TOTAL_OPERACION",
                "CONTADO", "ANTICIPO_APLICADO", "TOTAL_CANCELADO", "VUELTO",
                "VENDEDOR_CODIGO", "USUARIO_CODIGO", "ESTACION_CODIGO", "TEMPORAL",
            ],
            where_sql=(
                "COALESCE(\"TEMPORAL\", 'F') <> 'T' "
                "AND TRIM(COALESCE(\"DOCUMENTO\", '')) <> '' "
                "AND \"TIPO_DOCUMENTO\" IN ('ANT', 'PAG', 'NCR', 'RDD')"
            ),
            order_sql='"CORRELATIVO" DESC',
        )

        for x in cxc_rows:
            corr = int(x["CORRELATIVO"])
            tipo_doc = (x.get("TIPO_DOCUMENTO") or "ANT").upper()
            concepto = x.get("CONCEPTO") or ""
            dets = cxc_det_map.get(corr, [])

            # Clasificación: si apunta a una FAC conocida hereda su categoría; si no, por concepto
            doc_rel_tipo = None
            doc_rel_num = None
            categoria_heredada = None
            items_cxc = []

            for idx, d in enumerate(dets, start=1):
                t_rel = d.get("TIPO_DOCUMENTO_REL")
                n_rel = d.get("DOCUMENTO_REL")
                if idx == 1:
                    doc_rel_tipo, doc_rel_num = t_rel, n_rel
                if t_rel == "FAC" and n_rel in categoria_por_fac:
                    categoria_heredada = categoria_por_fac[n_rel]
                monto_it = a_float(d.get("TOTAL_CANCELAR") or d.get("TOTAL"))
                items_cxc.append({
                    "numero_linea": idx,
                    "producto_codigo": n_rel,
                    "producto_tipo": "S" if (categoria_heredada and categoria_heredada[0] == "SERVICIO") else "T",
                    "descripcion": f"Aplicación a {t_rel or 'DOC'}-{n_rel or ''}".strip(),
                    "deposito_codigo": None,
                    "unidad": "UND",
                    "cantidad": 1.0,
                    "precio_unitario": monto_it,
                    "descuento": 0.0,
                    "impuesto": 0.0,
                    "subtotal": monto_it,
                    "servidor_codigo": None,
                })

            if categoria_heredada:
                categoria, t_serv, t_prod = categoria_heredada
            else:
                categoria, t_serv, t_prod = clasificar_por_concepto(concepto, tipo_doc)

            if not items_cxc:
                items_cxc.append({
                    "numero_linea": 1,
                    "producto_codigo": tipo_doc,
                    "producto_tipo": "S" if categoria == "SERVICIO" else "T",
                    "descripcion": concepto or f"Documento {tipo_doc} {x.get('DOCUMENTO')}",
                    "deposito_codigo": None,
                    "unidad": "UND",
                    "cantidad": 1.0,
                    "precio_unitario": a_float(x.get("TOTAL_OPERACION")),
                    "descuento": 0.0,
                    "impuesto": a_float(x.get("IMPUESTO")),
                    "subtotal": a_float(x.get("TOTAL_OPERACION")),
                    "servidor_codigo": None,
                })

            caja = caja_por_rel.get(("CXC", corr))
            num_rdc = caja.get("DOCUMENTO") if caja else None
            pagos = caja_det_map.get(int(caja["CORRELATIVO"]), []) if caja else []

            desg = cxc_pago_map.get(corr)
            if not pagos and desg:
                for col, cod in (
                    ("EFECTIVO", "EF"), ("TRANSFERENCIA", "TR"),
                    ("TARJETA_DEBITO", "TD"), ("TARJETA_CREDITO", "TC"),
                    ("DEPOSITO_BANCARIO", "DP"), ("CHEQUE", "CH"),
                    ("ANTICIPO", "AN"), ("NOTA_CREDITO", "NC"),
                ):
                    m = a_float(desg.get(col))
                    if m > 0:
                        pagos.append({
                            "tipo_formapago": cod,
                            "monto": m,
                            "numero_referencia": desg.get("DEPOSITO_BANCARIO_NUMERO") if cod == "DP" else None,
                            "banco_codigo": None,
                            "cuenta_bancaria": None,
                            "fecha_pago": x.get("FECHA_EMISION"),
                        })

            fecha_e, hora_e, fecha_hora = normalizar_fecha_hora(x.get("FECHA_EMISION"), x.get("HORA_EMISION"))
            mon_cod = x.get("MONEDA_CODIGO") or "02"
            total_op = a_float(x.get("TOTAL_OPERACION"))
            total_canc = a_float(
                (desg.get("TOTAL_CANCELADO") if desg else None)
                or x.get("TOTAL_CANCELADO")
                or total_op
            )

            recibos.append({
                "valery_uid": f"CXC-{corr}",
                "origen_modulo": "CXC",
                "tipo_documento": tipo_doc,
                "categoria_operacion": categoria,
                "tiene_servicios": t_serv,
                "tiene_productos": t_prod,
                "correlativo_valery": corr,
                "numero_documento": x.get("DOCUMENTO") or "",
                "numero_recibo_caja": num_rdc,
                "tipo_doc_relacionado": doc_rel_tipo,
                "numero_doc_relacionado": doc_rel_num,
                "fecha_emision": fecha_e,
                "hora_emision": hora_e,
                "fecha_hora_emision": fecha_hora,
                "cliente_codigo": x.get("CLIENTE_CODIGO"),
                "cliente_nombre": x.get("CLIENTE_NOMBRE") or "CLIENTE GENERAL",
                "cliente_rif": x.get("CLIENTE_RIF"),
                "cliente_telefono": x.get("CLIENTE_TELEFONOS"),
                "cliente_direccion": x.get("CLIENTE_DIRECCION"),
                "moneda_codigo": mon_cod,
                "moneda_simbolo": monedas.get(mon_cod, "$"),
                "tasa_cambio": a_float(x.get("FACTOR_CAMBIO"), 1.0),
                "subtotal": a_float(x.get("TOTAL_NETO")),
                "descuento": 0.0,
                "impuesto": a_float(x.get("IMPUESTO")),
                "total_operacion": total_op,
                "total_cancelado": total_canc,
                "vuelto": a_float(x.get("VUELTO")),
                "forma_pago_resumen": resumen_pago_desde_montos(desg or caja or x, pagos),
                "concepto": concepto or None,
                "vendedor_codigo": x.get("VENDEDOR_CODIGO"),
                "usuario_codigo": x.get("USUARIO_CODIGO"),
                "estacion": x.get("ESTACION_CODIGO"),
                "estatus": "ANULADA" if corr in cxc_anuladas else "EMITIDA",
                "items": items_cxc,
                "pagos": pagos,
            })

    return recibos


def extraer_productos(cur):
    tablas = obtener_tablas(cur)

    # Catálogos auxiliares
    departamentos = {}
    if "DEPARTAMENTOS" in tablas:
        for d in seleccionar_columnas(cur, "DEPARTAMENTOS", ["CODIGO", "NOMBRE", "DESCRIPCION"]):
            cod = d.get("CODIGO")
            if cod:
                departamentos[cod] = d.get("NOMBRE") or d.get("DESCRIPCION") or cod

    depositos_cat = {}
    if "DEPOSITOS" in tablas:
        for d in seleccionar_columnas(cur, "DEPOSITOS", ["CODIGO", "NOMBRE", "DESCRIPCION"]):
            cod = d.get("CODIGO")
            if cod:
                depositos_cat[cod] = d.get("NOMBRE") or d.get("DESCRIPCION") or cod

    unidades = {}
    if "UNIDADES" in tablas:
        for u in seleccionar_columnas(cur, "UNIDADES", ["CODIGO", "NOMBRE", "DESCRIPCION"]):
            cod = u.get("CODIGO")
            if cod:
                unidades[cod] = u.get("NOMBRE") or u.get("DESCRIPCION") or cod

    marcas = {}
    if "MARCAS" in tablas:
        for m in seleccionar_columnas(cur, "MARCAS", ["CODIGO", "NOMBRE", "DESCRIPCION"]):
            cod = m.get("CODIGO")
            if cod:
                marcas[cod] = m.get("NOMBRE") or m.get("DESCRIPCION") or cod

    # Stock por depósito
    stock_por_producto = defaultdict(list)
    if "PRODUCTOS_TERMINADOS_DEPOSITOS" in tablas:
        for row in seleccionar_columnas(
            cur,
            "PRODUCTOS_TERMINADOS_DEPOSITOS",
            ["PRODUCTO_CODIGO", "DEPOSITO_CODIGO", "EXISTENCIA_ACTUAL"],
        ):
            cod_p = row.get("PRODUCTO_CODIGO")
            cod_d = row.get("DEPOSITO_CODIGO") or "01"
            if not cod_p:
                continue
            stock_por_producto[cod_p].append({
                "deposito_codigo": cod_d,
                "deposito_nombre": depositos_cat.get(cod_d, f"Depósito {cod_d}"),
                "existencia_actual": a_float(row.get("EXISTENCIA_ACTUAL")),
            })

    campos_producto = [
        "CODIGO_PRODUCTO", "TIPO_PRODUCTO", "NOMBRE", "NOMBRE_CORTO", "REFERENCIA",
        "MARCA", "MARCA_CODIGO", "MODELO", "DEPARTAMENTO_CODIGO",
        "UNIDAD", "UNIDAD_CODIGO", "MONEDA_CODIGO", "EXENTO_IMPUESTO", "ALICUOTA_IMPUESTO",
        "COSTO_UNITARIO", "COSTO_CALCULADO", "COSTO_PROMEDIO",
        "PRECIO_MAXIMO", "PRECIO_OFERTA", "PRECIO_MAYOR", "PRECIO_MINIMO",
        "ESTATUS", "FECHA_CREADO", "FECHA_MODIFICADO",
    ]

    fuentes = [
        ("PRODUCTOS_TERMINADOS", "T"),
        ("PRODUCTOS_SERVICIOS", "S"),
        ("PRODUCTOS_COMPUESTOS", "C"),
    ]

    productos_unicos = {}

    for tabla, tipo_default in fuentes:
        if tabla not in tablas:
            continue
        for p in seleccionar_columnas(cur, tabla, campos_producto):
            cod = p.get("CODIGO_PRODUCTO")
            if not cod:
                continue

            dep_cod = p.get("DEPARTAMENTO_CODIGO")
            uni_cod = p.get("UNIDAD") or p.get("UNIDAD_CODIGO")
            marca_raw = p.get("MARCA") or p.get("MARCA_CODIGO")
            marca_txt = marcas.get(marca_raw, marca_raw) if marca_raw not in (None, "", "00") else None

            deps = stock_por_producto.get(cod, [])
            stock_total = sum(d["existencia_actual"] for d in deps)

            exento = p.get("EXENTO_IMPUESTO")
            es_exento = 1 if str(exento).upper() in ("T", "1", "S", "TRUE") else 0

            estatus_raw = str(p.get("ESTATUS") or "A").upper()
            estatus = "INACTIVO" if estatus_raw in ("I", "INACTIVO", "F", "0") else "ACTIVO"

            productos_unicos[cod] = {
                "codigo_producto": cod,
                "tipo_producto": (p.get("TIPO_PRODUCTO") or tipo_default).upper()[:1],
                "nombre": p.get("NOMBRE") or cod,
                "nombre_corto": p.get("NOMBRE_CORTO"),
                "referencia": p.get("REFERENCIA"),
                "marca": marca_txt,
                "modelo": p.get("MODELO"),
                "departamento_codigo": dep_cod,
                "departamento_nombre": departamentos.get(dep_cod) if dep_cod else None,
                "unidad": unidades.get(uni_cod, uni_cod) if uni_cod else None,
                "moneda_codigo": p.get("MONEDA_CODIGO") or "02",
                "exento_impuesto": es_exento,
                "alicuota_impuesto": a_float(p.get("ALICUOTA_IMPUESTO")),
                "costo_unitario": a_float(p.get("COSTO_UNITARIO")),
                "costo_calculado": a_float(p.get("COSTO_CALCULADO")),
                "costo_promedio": a_float(p.get("COSTO_PROMEDIO")),
                "precio_maximo": a_float(p.get("PRECIO_MAXIMO")),
                "precio_oferta": a_float(p.get("PRECIO_OFERTA")),
                "precio_mayor": a_float(p.get("PRECIO_MAYOR")),
                "precio_minimo": a_float(p.get("PRECIO_MINIMO")),
                "stock_total": stock_total,
                "estatus": estatus,
                "fecha_creado": p.get("FECHA_CREADO"),
                "fecha_modificado": p.get("FECHA_MODIFICADO"),
                "depositos": deps,
            }

    return list(productos_unicos.values())


def enviar_en_lotes(tipo_api, modulo_log, registros, tamano_lote):
    total = len(registros)
    insertados = 0
    actualizados = 0

    print(f"[{modulo_log}] Enviando {total} registros en lotes de {tamano_lote}...")
    for i in range(0, total, tamano_lote):
        lote = registros[i:i + tamano_lote]
        resp = enviar_api(tipo_api, lote, tabla_origen=modulo_log, total_registros=len(lote))
        ins = int(resp.get("insertados", 0))
        act = int(resp.get("actualizados", 0))
        insertados += ins
        actualizados += act
        print(f"   Lote {i + 1}-{i + len(lote)}/{total}: +{ins} nuevos, ~{act} actualizados")
        if i + tamano_lote < total:
            time.sleep(0.5)

    enviar_api(
        "sync_log",
        {
            "modulo": modulo_log,
            "estado": "OK",
            "recibidos": total,
            "insertados": insertados,
            "actualizados": actualizados,
            "mensaje": f"Sincronización completada ({insertados} nuevos, {actualizados} actualizados)",
        },
    )
    print(f"[{modulo_log}] OK -> Total: {total} | Nuevos: {insertados} | Actualizados: {actualizados}\n")


def main():
    cargar_env(BASE_DIR / ".env")

    parser = argparse.ArgumentParser(description="Sincronizador Valery -> recibos.caronicomputer.com")
    parser.add_argument("--probar", action="store_true", help="Verifica conexión con Firebird y la API")
    parser.add_argument("--recibos", action="store_true", help="Sincroniza todos los recibos (Servicios y Compras)")
    parser.add_argument("--productos", action="store_true", help="Sincroniza todo el catálogo de productos y servicios")
    parser.add_argument("--todo", action="store_true", help="Sincroniza recibos y productos en una sola ejecución")

    args = parser.parse_args()
    if not any([args.probar, args.recibos, args.productos, args.todo]):
        parser.print_help()
        sys.exit(0)

    con = conectar_firebird()
    try:
        cur = con.cursor()
        if args.probar:
            tablas = obtener_tablas(cur)
            print(f"Firebird OK: {len(tablas)} tablas detectadas.")
            print("API:", enviar_api("ping", {"total_tablas": len(tablas)}))
            return

        if args.recibos or args.todo:
            recibos = extraer_recibos(cur)
            enviar_en_lotes("recibos_lote", "RECIBOS", recibos, tamano_lote=100)

        if args.productos or args.todo:
            productos = extraer_productos(cur)
            enviar_en_lotes("productos_lote", "PRODUCTOS", productos, tamano_lote=200)
    finally:
        con.close()


if __name__ == "__main__":
    main()
