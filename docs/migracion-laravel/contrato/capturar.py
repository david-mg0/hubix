"""Captura respuestas golden de la API Python (FastAPI) para comparar paridad con Laravel.

Uso:
    python docs/migracion-laravel/contrato/capturar.py http://127.0.0.1:8001
"""
from __future__ import annotations

import json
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


def login(client: httpx.Client, correo: str) -> str:
    r = client.post("/api/v1/auth/login", json={"correo": correo, "contrasena": PASSWORD})
    r.raise_for_status()
    return r.json()["access_token"]


def get_json(client: httpx.Client, token: str | None, path: str) -> tuple[int, Any]:
    headers = {"Authorization": f"Bearer {token}"} if token else {}
    r = client.get(path, headers=headers, timeout=20.0)
    try:
        body = r.json()
    except Exception:
        body = r.text
    return r.status_code, body


def nombre_archivo(rol: str, path: str) -> str:
    limpio = path.lstrip("/").replace("/", "__").replace("?", "_").replace("&", "_").replace("=", "-")
    return f"{rol}__{limpio}.json"


def main() -> None:
    base_url = sys.argv[1] if len(sys.argv) > 1 else "http://127.0.0.1:8001"
    GOLDEN_DIR.mkdir(parents=True, exist_ok=True)
    client = httpx.Client(base_url=base_url, timeout=20.0)

    tokens = {rol: login(client, correo) for rol, correo in CUENTAS.items()}

    llamadas: list[tuple[str, str]] = [
        ("public", "/salud"),
        ("admin", "/api/v1/auth/yo"),
        ("admin", "/api/v1/sintomas"),
        ("admin", "/api/v1/admin/tablero"),
        ("admin", "/api/v1/admin/usuarios"),
        ("admin", "/api/v1/admin/trabajos"),
        ("admin", "/api/v1/admin/mapa?calle_numero=Av%20Revolucion%20123&colonia=Centro&ciudad=Tijuana&estado=Baja%20California&codigo_postal=22000"),
        ("admin", "/api/v1/admin/ingresos"),
        ("admin", "/api/v1/admin/auditoria"),
        ("admin", "/api/v1/admin/reportes"),
        ("admin", "/api/v1/admin/tarifas"),
        ("admin", "/api/v1/admin/conversiones"),
        ("cliente", "/api/v1/auth/yo"),
        ("cliente", "/api/v1/equipos"),
        ("cliente", "/api/v1/solicitudes"),
        ("cliente", "/api/v1/reportes"),
        ("cliente", "/api/v1/historial"),
        ("proveedor", "/api/v1/auth/yo"),
        ("proveedor", "/api/v1/proveedor/tablero"),
        ("proveedor", "/api/v1/proveedor/categorias"),
        ("proveedor", "/api/v1/proveedor/perfil"),
        ("proveedor", "/api/v1/proveedor/solicitudes"),
        ("proveedor", "/api/v1/proveedor/por-cotizar"),
        ("proveedor", "/api/v1/empresa/usuarios"),
        ("proveedor", "/api/v1/empresa/conversion/estado"),
        ("proveedor", "/api/v1/historial"),
        ("tecnico", "/api/v1/auth/yo"),
        ("negocio", "/api/v1/auth/yo"),
        ("negocio", "/api/v1/equipos"),
        ("negocio", "/api/v1/solicitudes"),
    ]

    resultados: dict[str, tuple[int, Any]] = {}
    for rol, path in llamadas:
        tok = None if rol == "public" else tokens[rol]
        status, body = get_json(client, tok, path)
        resultados[f"{rol}:{path}"] = (status, body)
        out = {"rol": rol, "path": path, "status": status, "body": body}
        (GOLDEN_DIR / nombre_archivo(rol, path)).write_text(
            json.dumps(out, ensure_ascii=False, indent=2), encoding="utf-8"
        )

    # Descubrir IDs reales para endpoints paramétricos
    dinamicas: list[tuple[str, str]] = []
    usuarios = resultados["admin:/api/v1/admin/usuarios"][1]
    if isinstance(usuarios, list) and usuarios:
        dinamicas.append(("admin", f"/api/v1/admin/usuarios/{usuarios[0]['id']}"))
        prov_u = next((u for u in usuarios if u.get("perfil_proveedor_id")), None)
        if prov_u:
            dinamicas.append(("admin", f"/api/v1/admin/perfiles-proveedor/{prov_u['perfil_proveedor_id']}"))
        cli_u = next((u for u in usuarios if u.get("perfil_cliente_id")), None)
        if cli_u:
            dinamicas.append(("proveedor", f"/api/v1/clientes/{cli_u['perfil_cliente_id']}/historial"))

    trabajos = resultados["admin:/api/v1/admin/trabajos"][1]
    if isinstance(trabajos, list) and trabajos:
        t0 = trabajos[0]
        sid = t0.get("solicitud_id") or t0.get("id")
        if sid:
            dinamicas.append(("admin", f"/api/v1/admin/trabajos/{sid}"))
            dinamicas.append(("cliente", f"/api/v1/solicitudes/{sid}/cotizaciones"))
        con_srv = next((x for x in trabajos if x.get("estado_servicio") is not None), None)
        if con_srv:
            s_id = con_srv.get("solicitud_id") or con_srv.get("id")
            _, exp = get_json(client, tokens["admin"], f"/api/v1/admin/trabajos/{s_id}")
            if isinstance(exp, dict) and isinstance(exp.get("servicio"), dict) and exp["servicio"].get("id"):
                dinamicas.append(("admin", f"/api/v1/servicios/{exp['servicio']['id']}"))

    equipos = resultados["cliente:/api/v1/equipos"][1]
    if isinstance(equipos, list) and equipos:
        dinamicas.append(("cliente", f"/api/v1/equipos/{equipos[0]['id']}"))

    for rol, path in dinamicas:
        tok = tokens[rol]
        status, body = get_json(client, tok, path)
        out = {"rol": rol, "path": path, "status": status, "body": body}
        (GOLDEN_DIR / nombre_archivo(rol, path)).write_text(
            json.dumps(out, ensure_ascii=False, indent=2), encoding="utf-8"
        )

    manifest = [{"rol": r, "path": p, "file": nombre_archivo(r, p)} for r, p in (llamadas + dinamicas)]
    MANIFEST_PATH.write_text(json.dumps(manifest, ensure_ascii=False, indent=2), encoding="utf-8")
    print(f"Capturados {len(manifest)} endpoints en {GOLDEN_DIR}")


if __name__ == "__main__":
    main()
