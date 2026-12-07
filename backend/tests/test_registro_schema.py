import pytest
from pydantic import ValidationError

from app.models.enums import TipoPerfilCliente, TipoPerfilProveedor
from app.schemas.auth import RegistroCliente, RegistroProveedor
from app.services.cobertura_proveedor import CoberturaProveedorIn, ProveedorRazonIn

UBICACION = {
    "calle_numero": "Calle 1",
    "colonia": "Centro",
    "ciudad": "Tijuana",
    "estado": "Baja California",
    "codigo_postal": "22000",
}

_COBERTURA = CoberturaProveedorIn(
    intenciones=["arreglar"],
    razones=[ProveedorRazonIn(intencion="arreglar", codigo="sin_internet")],
)


def test_cliente_persona_no_exige_nombre_comercial() -> None:
    datos = RegistroCliente(
        nombre="Ana",
        correo="Ana@Example.com",
        contrasena="secreta123",
        telefono="6641234567",
        tipo=TipoPerfilCliente.persona,
        ubicacion=UBICACION,
    )
    assert datos.correo == "ana@example.com"
    assert datos.telefono == "6641234567"


def test_cliente_rechaza_establecimiento() -> None:
    with pytest.raises(ValidationError):
        RegistroCliente(
            nombre="Ana",
            correo="ana@example.com",
            contrasena="secreta123",
            telefono="6641234567",
            tipo="establecimiento",
            ubicacion=UBICACION,
        )


def test_cliente_empresa_exige_nombre_comercial() -> None:
    with pytest.raises(ValidationError):
        RegistroCliente(
            nombre="Ana",
            correo="ana@example.com",
            contrasena="secreta123",
            telefono="6641234567",
            tipo=TipoPerfilCliente.empresa,
            ubicacion=UBICACION,
        )


def test_proveedor_exige_cobertura() -> None:
    with pytest.raises(ValidationError):
        RegistroProveedor(
            nombre="Luis",
            correo="luis@example.com",
            contrasena="secreta123",
            telefono="6641234567",
            tipo=TipoPerfilProveedor.empresa,
            nombre_comercial="Soporte Norte",
            descripcion="Redes",
            cobertura=CoberturaProveedorIn(intenciones=["arreglar"], razones=[]),
            ubicacion=UBICACION,
        )


def test_codigo_postal_de_cinco_digitos() -> None:
    with pytest.raises(ValidationError):
        RegistroCliente(
            nombre="Ana",
            correo="ana@example.com",
            contrasena="secreta123",
            telefono="6641234567",
            tipo=TipoPerfilCliente.persona,
            ubicacion={**UBICACION, "codigo_postal": "220"},
        )


def test_cliente_permite_alta_sin_ubicacion() -> None:
    datos = RegistroCliente(
        nombre="Ana",
        correo="ana@example.com",
        contrasena="secreta123",
        telefono="6641234567",
        tipo=TipoPerfilCliente.persona,
    )
    assert datos.ubicacion is None


def test_proveedor_permite_alta_sin_ubicacion() -> None:
    datos = RegistroProveedor(
        nombre="Luis",
        correo="luis@example.com",
        contrasena="secreta123",
        telefono="6641234567",
        tipo=TipoPerfilProveedor.empresa,
        nombre_comercial="Soporte Norte",
        descripcion="Redes y campo",
        cobertura=_COBERTURA,
    )
    assert datos.ubicacion is None


def test_proveedor_rechaza_razon_de_intencion_no_marcada() -> None:
    with pytest.raises(ValidationError):
        RegistroProveedor(
            nombre="Luis",
            correo="luis@example.com",
            contrasena="secreta123",
            telefono="6641234567",
            tipo=TipoPerfilProveedor.empresa,
            nombre_comercial="Soporte Norte",
            descripcion="Redes",
            cobertura=CoberturaProveedorIn(
                intenciones=["instalar"],
                razones=[ProveedorRazonIn(intencion="arreglar", codigo="lento")],
            ),
        )