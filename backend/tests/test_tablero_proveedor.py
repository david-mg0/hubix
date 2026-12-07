from collections.abc import AsyncIterator
from uuid import uuid4

from fastapi.testclient import TestClient

from app.api.deps import get_session, usuario_actual
from app.db.session import get_session as sesion_real
from app.main import app
from app.models.entities import Usuario
from app.models.enums import FuncionProveedor, TipoCuenta


def _usuario_proveedor_admin() -> Usuario:
    return Usuario(
        nombre="Admin proveedor",
        correo="proveedor@example.com",
        contrasena_hash="hash",
        telefono="6640000000",
        tipo_cuenta=TipoCuenta.empresa,
        funcion=FuncionProveedor.administrativo,
        perfil_proveedor_id=uuid4(),
    )


def _usuario_tecnico() -> Usuario:
    return Usuario(
        nombre="Técnico",
        correo="tecnico@example.com",
        contrasena_hash="hash",
        telefono="6640000001",
        tipo_cuenta=TipoCuenta.empresa,
        funcion=FuncionProveedor.tecnico,
        perfil_proveedor_id=uuid4(),
    )


def _usuario_cliente() -> Usuario:
    return Usuario(
        nombre="Cliente",
        correo="cliente@example.com",
        contrasena_hash="hash",
        telefono="6640000002",
        tipo_cuenta=TipoCuenta.cliente,
        perfil_cliente_id=uuid4(),
    )


async def _sesion_vacia() -> AsyncIterator[None]:
    yield None


def _get_tablero_como(usuario: Usuario) -> int:
    async def como() -> Usuario:
        return usuario

    app.dependency_overrides[get_session] = _sesion_vacia
    app.dependency_overrides[sesion_real] = _sesion_vacia
    app.dependency_overrides[usuario_actual] = como
    try:
        with TestClient(app) as cliente:
            return cliente.get(
                "/api/v1/proveedor/tablero",
                headers={"authorization": "Bearer prueba"},
            ).status_code
    finally:
        app.dependency_overrides.clear()


def test_tablero_proveedor_rechaza_cliente_y_tecnico() -> None:
    assert _get_tablero_como(_usuario_cliente()) == 403
    assert _get_tablero_como(_usuario_tecnico()) == 403


def test_tablero_proveedor_rechaza_admin_plataforma() -> None:
    admin = Usuario(
        nombre="Admin",
        correo="admin@example.com",
        contrasena_hash="hash",
        telefono="6640000003",
        tipo_cuenta=TipoCuenta.administrador,
    )

    async def como_admin() -> Usuario:
        return admin

    app.dependency_overrides[get_session] = _sesion_vacia
    app.dependency_overrides[sesion_real] = _sesion_vacia
    app.dependency_overrides[usuario_actual] = como_admin
    try:
        with TestClient(app) as cliente:
            respuesta = cliente.get(
                "/api/v1/proveedor/tablero",
                headers={"authorization": "Bearer prueba"},
            )
        assert respuesta.status_code == 403
    finally:
        app.dependency_overrides.clear()