"""Compara las respuestas de una API destino (Laravel) contra el golden capturado de Python.

Uso:
    python docs/migracion-laravel/contrato/comparar.py http://127.0.0.1:8000 [--filter admin]
"""
from __future__ import annotations

import argparse
import json
import re
import sys
from pathlib import Path
from typing import Any

import httpx

BASE_DIR = Path(__file__).resolve().parent
GOLDEN_DIR = BASE_DIR / "golden"
MANIFEST_PATH = BASE_DIR / "manifest.json"

CUENTAS = {
    "admin": "admin@example.com",
    "cliente": "cliente@example.com",
    "proveedor": "proveedor@example.com",
    "tecnico": "tecnico@example.com",
    "negocio": "negocio@example.com",
}
PASSWORD = "demo12345"
UUID_RE = re.compile(r"[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}", re.I)


def login(client: httpx.Client, correo: str) -> str:
    r = client.post("/api/v1/auth/login", json={"correo": correo, "contrasena": PASSWORD})
    r.raise_for_status()
    return r.json()["access_token"]


def tipo_json(v: Any) -> str:
    if v is None:
        return "null"
    if isinstance(v, bool):
        return "bool"
    if isinstance(v, int):
        return "int"
    if isinstance(v, float):
        return "float"
    if isinstance(v, str):
        return "str"
    if isinstance(v, list):
        return "list"
    if isinstance(v, dict):
        return "dict"
    return type(v).__name__


def comparar_estructura(golden: Any, actual: Any, ruta: str, diffs: list[str]) -> None:
    tg, ta = tipo_json(golden), tipo_json(actual)
    if tg == "null" or ta == "null":
        # null vs typed is allowed for nullable fields, only report if you want strictness
        return
    if {tg, ta} == {"int", "float"}:
        return
    if tg != ta:
        diffs.append(f"{ruta}: tipo distinto golden={tg} vs actual={ta}")
        return
    if isinstance(golden, dict):
        kg = set(golden.keys())
        ka = set(actual.keys())
        for faltante in sorted(kg - ka):
            diffs.append(f"{ruta}.{faltante}: falta en actual")
        for extra in sorted(ka - kg):
            diffs.append(f"{ruta}.{extra}: extra en actual")
        for k in sorted(kg & ka):
            comparar_estructura(golden[k], actual[k], f"{ruta}.{k}", diffs)
    elif isinstance(golden, list) and golden and actual:
        comparar_estructura(golden[0], actual[0], f"{ruta}[0]", diffs)


def resolver_ruta_dinamica(path: str, client: httpx.Client, tokens: dict[str, str]) -> str:
    """Reemplaza UUIDs del golden por IDs equivalentes de la BD destino."""
    if not UUID_RE.search(path):
        return path
    admin_h = {"Authorization": f"Bearer {tokens['admin']}"}
    if path.startswith("/api/v1/admin/usuarios/"):
        u = client.get("/api/v1/admin/usuarios", headers=admin_h).json()
        return f"/api/v1/admin/usuarios/{u[0]['id']}" if u else path
    if path.startswith("/api/v1/admin/perfiles-proveedor/"):
        u = client.get("/api/v1/admin/usuarios", headers=admin_h).json()
        p = next((x for x in u if x.get("perfil_proveedor_id")), None)
        return f"/api/v1/admin/perfiles-proveedor/{p['perfil_proveedor_id']}" if p else path
    if "/clientes/" in path and path.endswith("/historial"):
        u = client.get("/api/v1/admin/usuarios", headers=admin_h).json()
        c = next((x for x in u if x.get("perfil_cliente_id")), None)
        return f"/api/v1/clientes/{c['perfil_cliente_id']}/historial" if c else path
    if path.startswith("/api/v1/admin/trabajos/"):
        t = client.get("/api/v1/admin/trabajos", headers=admin_h).json()
        sid = t[0].get("solicitud_id") or t[0].get("id") if t else None
        return f"/api/v1/admin/trabajos/{sid}" if sid else path
    if path.startswith("/api/v1/solicitudes/") and path.endswith("/cotizaciones"):
        cli_h = {"Authorization": f"Bearer {tokens['cliente']}"}
        sols = client.get("/api/v1/solicitudes", headers=cli_h).json()
        sid = sols[0].get("id") if sols else None
        return f"/api/v1/solicitudes/{sid}/cotizaciones" if sid else path
    if path.startswith("/api/v1/servicios/"):
        t = client.get("/api/v1/admin/trabajos", headers=admin_h).json()
        con_srv = next((x for x in t if x.get("estado_servicio") is not None), None)
        if con_srv:
            s_id = con_srv.get("solicitud_id") or con_srv.get("id")
            exp = client.get(f"/api/v1/admin/trabajos/{s_id}", headers=admin_h).json()
            sv = exp.get("servicio", {}).get("id") if isinstance(exp, dict) and isinstance(exp.get("servicio"), dict) else None
            if sv:
                return f"/api/v1/servicios/{sv}"
        return path
    if path.startswith("/api/v1/equipos/"):
        cli_h = {"Authorization": f"Bearer {tokens['cliente']}"}
        eq = client.get("/api/v1/equipos", headers=cli_h).json()
        return f"/api/v1/equipos/{eq[0]['id']}" if eq else path
    return path


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument("base_url", nargs="?", default="http://127.0.0.1:8000")
    parser.add_argument("--filter", default="")
    args = parser.parse_args()

    manifest = json.loads(MANIFEST_PATH.read_text(encoding="utf-8"))
    client = httpx.Client(base_url=args.base_url, timeout=20.0)
    tokens = {rol: login(client, correo) for rol, correo in CUENTAS.items()}

    total = 0
    con_diffs = 0
    for item in manifest:
        if args.filter and args.filter not in item["path"]:
            continue
        total += 1
        golden_doc = json.loads((GOLDEN_DIR / item["file"]).read_text(encoding="utf-8"))
        rol = item["rol"]
        path = resolver_ruta_dinamica(item["path"], client, tokens)
        headers = {} if rol == "public" else {"Authorization": f"Bearer {tokens[rol]}"}
        r = client.get(path, headers=headers)
        diffs: list[str] = []
        if r.status_code != golden_doc["status"]:
            diffs.append(f"HTTP status golden={golden_doc['status']} vs actual={r.status_code}")
        else:
            try:
                actual_body = r.json()
                comparar_estructura(golden_doc["body"], actual_body, "$", diffs)
            except Exception as exc:
                diffs.append(f"No JSON válido: {exc}")

        if diffs:
            con_diffs += 1
            print(f"[DIFF] {rol} {item['path']} ({path}):")
            for d in diffs:
                print(f"   - {d}")
        else:
            print(f"[OK]   {rol} {item['path']}")

    print(f"\nResumen: {total - con_diffs}/{total} sin diferencias.")
    sys.exit(1 if con_diffs else 0)


if __name__ == "__main__":
    main()
