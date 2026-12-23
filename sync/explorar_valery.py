import argparse
import datetime
import decimal
import json
import os
import sys
from pathlib import Path

import fdb
from dotenv import load_dotenv

BASE_DIR = Path(__file__).resolve().parent
load_dotenv(BASE_DIR / ".env")

FIELD_TYPES = {
    7: "SMALLINT",
    8: "INTEGER",
    10: "FLOAT",
    12: "DATE",
    13: "TIME",
    14: "CHAR",
    16: "BIGINT/NUMERIC",
    27: "DOUBLE PRECISION",
    35: "TIMESTAMP",
    37: "VARCHAR",
    261: "BLOB",
}

KEYWORDS_DEFAULT = (
    "RECIB", "NOTA", "ENTREG", "DOC", "FACT", "VENTA",
    "COMPR", "COBR", "PAGO", "MOV", "DET", "ITEM", "SERV"
)


def serializar_valor(valor):
    if isinstance(valor, (datetime.datetime, datetime.date, datetime.time)):
        return valor.isoformat()
    if isinstance(valor, decimal.Decimal):
        return float(valor)
    if isinstance(valor, bytes):
        try:
            return valor.decode("cp1252", errors="replace").strip()
        except Exception:
            return f"<bytes len={len(valor)}>"
    if isinstance(valor, str):
        return valor.strip()
    return valor


def conectar():
    client_lib = os.getenv("FB_CLIENT_LIB", "").strip()
    if client_lib:
        fdb.load_api(client_lib)

    dsn = f"{os.getenv('FB_HOST', 'localhost')}/{os.getenv('FB_PORT', '3050')}:{os.getenv('FB_DATABASE')}"
    charset = os.getenv("FB_CHARSET", "WIN1252")

    con = fdb.connect(
        dsn=dsn,
        user=os.getenv("FB_USER", "SYSDBA"),
        password=os.getenv("FB_PASSWORD", "masterkey"),
        charset=charset,
    )

    # Transacción estrictamente de solo lectura
    tpb = bytes([
        fdb.isc_tpb_version3,
        fdb.isc_tpb_read,
        fdb.isc_tpb_read_committed,
        fdb.isc_tpb_rec_version,
        fdb.isc_tpb_nowait,
    ])
    con.begin(tpb=tpb)
    return con


def obtener_tablas(cur):
    cur.execute("""
        SELECT TRIM(RDB$RELATION_NAME)
        FROM RDB$RELATIONS
        WHERE COALESCE(RDB$SYSTEM_FLAG, 0) = 0
          AND RDB$VIEW_BLR IS NULL
        ORDER BY 1
    """)
    return [row[0] for row in cur.fetchall()]


def listar_tablas(cur, filtro=None, todas=False):
    tablas = obtener_tablas(cur)

    if filtro:
        patron = filtro.upper()
        filtradas = [t for t in tablas if patron in t.upper()]
    elif todas:
        filtradas = tablas
    else:
        filtradas = [t for t in tablas if any(k in t.upper() for k in KEYWORDS_DEFAULT)]

    print(f"\nTablas encontradas ({len(filtradas)} de {len(tablas)} totales):\n")
    for nombre in filtradas:
        print(f"  - {nombre}")


def inspeccionar_tabla(cur, tabla, limite=3, ordenar_por=None, guardar_json=False):
    tablas_validas = {t.upper(): t for t in obtener_tablas(cur)}
    nombre_real = tablas_validas.get(tabla.upper())

    if not nombre_real:
        print(f"Error: la tabla '{tabla}' no existe en la base de datos.", file=sys.stderr)
        sys.exit(1)

    # 1. Metadatos de columnas
    cur.execute("""
        SELECT
            TRIM(rf.RDB$FIELD_NAME) AS columna,
            f.RDB$FIELD_TYPE AS tipo,
            f.RDB$FIELD_LENGTH AS longitud,
            f.RDB$FIELD_SCALE AS escala,
            COALESCE(rf.RDB$NULL_FLAG, 0) AS not_null
        FROM RDB$RELATION_FIELDS rf
        JOIN RDB$FIELDS f ON rf.RDB$FIELD_SOURCE = f.RDB$FIELD_NAME
        WHERE TRIM(rf.RDB$RELATION_NAME) = ?
        ORDER BY rf.RDB$FIELD_POSITION
    """, (nombre_real,))

    columnas_meta = []
    print(f"\n=== ESTRUCTURA DE {nombre_real} ===\n")
    for col, tipo_id, longitud, escala, not_null in cur.fetchall():
        tipo_txt = FIELD_TYPES.get(tipo_id, f"TIPO_{tipo_id}")
        if escala and escala < 0:
            tipo_txt = f"{tipo_txt} (escala {abs(escala)})"
        elif tipo_id in (14, 37):
            tipo_txt = f"{tipo_txt}({longitud})"

        req = "NOT NULL" if not_null else "NULL"
        print(f"  {col:<32} {tipo_txt:<22} {req}")
        columnas_meta.append({"columna": col, "tipo": tipo_txt, "nullable": not bool(not_null)})

    # 2. Conteo total
    cur.execute(f'SELECT COUNT(*) FROM "{nombre_real}"')
    total_filas = cur.fetchone()[0]
    print(f"\nTotal de registros: {total_filas}")

    # 3. Muestra de registros
    order_clause = ""
    if ordenar_por:
        cols_validas = {c["columna"].upper(): c["columna"] for c in columnas_meta}
        col_orden = cols_validas.get(ordenar_por.upper())
        if not col_orden:
            print(f"Aviso: la columna '{ordenar_por}' no existe; se consultará sin ORDER BY.")
        else:
            order_clause = f' ORDER BY "{col_orden}" DESC'

    cur.execute(f'SELECT FIRST {int(limite)} * FROM "{nombre_real}"{order_clause}')
    nombres_cols = [desc[0].strip() for desc in cur.description]

    muestras = []
    for fila in cur.fetchall():
        registro = {
            nombres_cols[i]: serializar_valor(fila[i])
            for i in range(len(nombres_cols))
        }
        muestras.append(registro)

    print(f"\n=== MUESTRA ({len(muestras)} registros) ===\n")
    print(json.dumps(muestras, indent=2, ensure_ascii=False))

    if guardar_json:
        salida = BASE_DIR / f"muestra_{nombre_real.lower()}.json"
        payload = {
            "tabla": nombre_real,
            "total_registros": total_filas,
            "columnas": columnas_meta,
            "muestras": muestras,
        }
        salida.write_text(json.dumps(payload, indent=2, ensure_ascii=False), encoding="utf-8")
        print(f"\nEstructura y muestra guardadas en: {salida}")


def main():
    parser = argparse.ArgumentParser(description="Explorador de solo lectura para Valery (Firebird)")
    parser.add_argument("--tablas", action="store_true", help="Lista tablas candidatas de recibos/documentos")
    parser.add_argument("--todas", action="store_true", help="Lista absolutamente todas las tablas de usuario")
    parser.add_argument("--buscar", type=str, help="Filtra tablas cuyo nombre contenga este texto")
    parser.add_argument("--inspeccionar", type=str, help="Muestra columnas y registros de muestra de una tabla")
    parser.add_argument("--limite", type=int, default=3, help="Cantidad de registros de muestra (default: 3)")
    parser.add_argument("--ordenar", type=str, help="Columna para ordenar DESC (ej. FECHA o ID)")
    parser.add_argument("--guardar", action="store_true", help="Guarda el resultado en sync/muestra_<tabla>.json")

    args = parser.parse_args()

    if not any([args.tablas, args.todas, args.buscar, args.inspeccionar]):
        parser.print_help()
        sys.exit(0)

    con = conectar()
    try:
        cur = con.cursor()
        if args.inspeccionar:
            inspeccionar_tabla(cur, args.inspeccionar, args.limite, args.ordenar, args.guardar)
        else:
            listar_tablas(cur, filtro=args.buscar, todas=args.todas)
    finally:
        con.close()


if __name__ == "__main__":
    main()
