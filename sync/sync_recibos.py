# -*- coding: utf-8 -*-
import argparse
import datetime
import decimal
import os
import sys
from pathlib import Path

import fdb
import requests

BASE_DIR = Path(__file__).resolve().parent

KEYWORDS_RECIBOS = (
    "RECIB", "NOTA", "ENTREG", "DOC", "COBR", "PAGO", "SERV", "DET", "MOV", "VENTA"
)


def cargar_env(ruta: Path):
    """Carga variables desde .env sin depender de python-dotenv."""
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
    if hasattr(valor, "read"):  # Campos BLOB en Firebird
        try:
            contenido = valor.read()
            if isinstance(contenido, bytes):
                return contenido.decode("cp1252", errors="replace").strip()
            return str(contenido).strip()
        except Exception:
            return "<blob>"
    if isinstance(valor, (datetime.datetime, datetime.date, datetime.time)):
        return valor.isoformat()
    if isinstance(valor, decimal.Decimal):
        return float(valor)
    if isinstance(valor, bytes):
        return valor.decode("cp1252", errors="replace").strip()
    if isinstance(valor, str):
        return valor.strip()
    return valor


def conectar_firebird():
    cargar_libreria_firebird()

    host = os.getenv("FB_HOST", "localhost").strip()
    port = os.getenv("FB_PORT", "3050").strip()
    db_path = os.getenv("FB_DATABASE", "").strip()

    if not db_path:
        print("Error: falta FB_DATABASE en sync/.env", file=sys.stderr)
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


def enviar_al_servidor(tipo, payload, tabla_origen=None, total_registros=0):
    url = os.getenv("SYNC_API_URL", "").strip()
    token = os.getenv("SYNC_API_TOKEN", "").strip()

    if not url or not token:
        print("Error: faltan SYNC_API_URL o SYNC_API_TOKEN en sync/.env", file=sys.stderr)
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

    print("Servidor OK:", resp.json())


def obtener_tablas(cur):
    cur.execute("""
        SELECT TRIM(RDB$RELATION_NAME)
        FROM RDB$RELATIONS
        WHERE COALESCE(RDB$SYSTEM_FLAG, 0) = 0
          AND RDB$VIEW_BLR IS NULL
        ORDER BY 1
    """)
    return [r[0] for r in cur.fetchall()]


def modo_probar(cur):
    tablas = obtener_tablas(cur)
    print(f"Firebird OK: se detectaron {len(tablas)} tablas de usuario.")
    enviar_al_servidor(
        tipo="ping",
        tabla_origen="TEST",
        total_registros=len(tablas),
        payload={"mensaje": "Conexión Firebird y API verificadas", "total_tablas": len(tablas)},
    )


def modo_descubrir(cur, filtro=None):
    todas = obtener_tablas(cur)
    if filtro:
        candidatas = [t for t in todas if filtro.upper() in t.upper()]
    else:
        candidatas = [t for t in todas if any(k in t.upper() for k in KEYWORDS_RECIBOS)]

    resumen = {
        "total_tablas_bd": len(todas),
        "todas_las_tablas": todas,
        "candidatas_inspeccionadas": {},
    }

    for tabla in candidatas[:35]:
        try:
            cur.execute(f'SELECT COUNT(*) FROM "{tabla}"')
            total = cur.fetchone()[0]

            cur.execute(f'SELECT FIRST 2 * FROM "{tabla}"')
            cols = [d[0].strip() for d in cur.description]
            muestras = [
                {cols[i]: serializar(row[i]) for i in range(len(cols))}
                for row in cur.fetchall()
            ]

            resumen["candidatas_inspeccionadas"][tabla] = {
                "total_registros": total,
                "columnas": cols,
                "muestras": muestras,
            }
        except Exception as exc:
            resumen["candidatas_inspeccionadas"][tabla] = {"error": str(exc)}

    enviar_al_servidor(
        tipo="descubrimiento",
        tabla_origen=filtro or "AUTO",
        total_registros=len(resumen["candidatas_inspeccionadas"]),
        payload=resumen,
    )


def modo_enviar(cur, tabla, limite=50, ordenar_por=None):
    tablas_validas = {t.upper(): t for t in obtener_tablas(cur)}
    nombre_real = tablas_validas.get(tabla.upper())
    if not nombre_real:
        print(f"Error: la tabla '{tabla}' no existe en Valery.", file=sys.stderr)
        sys.exit(1)

    order_sql = ""
    if ordenar_por:
        cur.execute("""
            SELECT TRIM(RDB$FIELD_NAME)
            FROM RDB$RELATION_FIELDS
            WHERE TRIM(RDB$RELATION_NAME) = ?
        """, (nombre_real,))
        cols_validas = {r[0].upper(): r[0] for r in cur.fetchall()}
        col_orden = cols_validas.get(ordenar_por.upper())
        if col_orden:
            order_sql = f' ORDER BY "{col_orden}" DESC'
        else:
            print(f"Aviso: columna '{ordenar_por}' no encontrada; se enviará sin ORDER BY.")

    cur.execute(f'SELECT FIRST {int(limite)} * FROM "{nombre_real}"{order_sql}')
    cols = [d[0].strip() for d in cur.description]
    registros = [
        {cols[i]: serializar(row[i]) for i in range(len(cols))}
        for row in cur.fetchall()
    ]

    enviar_al_servidor(
        tipo="notas",
        tabla_origen=nombre_real,
        total_registros=len(registros),
        payload=registros,
    )


def main():
    cargar_env(BASE_DIR / ".env")

    parser = argparse.ArgumentParser(description="Sincronizador Valery -> recibos.caronicomputer.com")
    parser.add_argument("--probar", action="store_true", help="Verifica conexión con Firebird y con la API")
    parser.add_argument("--descubrir", action="store_true", help="Envía listado de tablas y muestras al servidor")
    parser.add_argument("--filtro", type=str, help="Filtra tablas en --descubrir (ej. RECIB)")
    parser.add_argument("--enviar", type=str, help="Nombre exacto de la tabla a extraer y enviar")
    parser.add_argument("--limite", type=int, default=50, help="Cantidad de registros a enviar (default: 50)")
    parser.add_argument("--ordenar", type=str, help="Columna para ordenar DESC al usar --enviar")

    args = parser.parse_args()
    if not any([args.probar, args.descubrir, args.enviar]):
        parser.print_help()
        sys.exit(0)

    con = conectar_firebird()
    try:
        cur = con.cursor()
        if args.probar:
            modo_probar(cur)
        elif args.descubrir:
            modo_descubrir(cur, filtro=args.filtro)
        else:
            modo_enviar(cur, args.enviar, limite=args.limite, ordenar_por=args.ordenar)
    finally:
        con.close()


if __name__ == "__main__":
    main()
