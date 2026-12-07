import asyncio
from uuid import uuid4

import pytest
from fastapi import HTTPException

from app.models.entities import CategoriaServicio, Usuario
from app.models.enums import FuncionProveedor, IntencionSolicitud, SintomaSolicitud, TipoCuenta
from app.schemas.solicitudes import SolicitudCrearIn
from app.services.solicitudes import _exigir_cliente, _exigir_proveedor, publicar
from tests.sesion_memoria import SesionMemoria
from tests.test_flujo_h3_h14 import _cliente, _categoria

_UBICACION = {
    "calle_numero": "Calle 1",
    "colonia": "Centro",
    "ciudad": "Tijuana",
    "estado": "Baja California",
    "codigo_postal": "22000",
}


def _usuario(tipo: TipoCuenta) -> Usuario:
    es_cliente = tipo == TipoCuenta.cliente
    return Usuario(
        nombre="Usuario de prueba",
        correo=f"{uuid4()}@example.com",
        contrasena_hash="hash",
        telefono="6640000000",
        tipo_cuenta=tipo,
        funcion=FuncionProveedor.administrativo if tipo in {TipoCuenta.proveedor, TipoCuenta.empresa} else (
            FuncionProveedor.administrativo_campo if tipo == TipoCuenta.negocio else None
        ),
        perfil_cliente_id=uuid4() if es_cliente else None,
        perfil_proveedor_id=None if es_cliente else uuid4(),
    )


def _datos() -> SolicitudCrearIn:
    return SolicitudCrearIn(
        titulo="Equipo sin red",
        descripcion="El equipo no logra conectarse.",
        categoria="Redes",
        intencion=IntencionSolicitud.arreglar,
        sintoma=SintomaSolicitud.sin_internet,
        ubicacion={
            "calle_numero": "Calle 1",
            "colonia": "Centro",
            "ciudad": "Tijuana",
            "estado": "Baja California",
            "codigo_postal": "22000",
        },
    )


def test_publicar_solicitud_exige_cliente() -> None:
    proveedor = _usuario(TipoCuenta.proveedor)

    with pytest.raises(HTTPException) as error:
        _exigir_cliente(proveedor)

    assert error.value.status_code == 403


def test_mercado_exige_proveedor() -> None:
    cliente = _usuario(TipoCuenta.cliente)

    with pytest.raises(HTTPException) as error:
        _exigir_proveedor(cliente)

    assert error.value.status_code == 403


def test_empresa_y_negocio_son_proveedor() -> None:
    _exigir_proveedor(_usuario(TipoCuenta.empresa))
    _exigir_proveedor(_usuario(TipoCuenta.negocio))


def test_solicitud_acepta_categoria_por_nombre_y_ubicacion() -> None:
    datos = _datos()

    assert datos.categoria == "Redes"
    assert datos.ubicacion.codigo_postal == "22000"


def test_solicitud_rechaza_publicacion_sin_razon() -> None:
    with pytest.raises(ValueError):
        SolicitudCrearIn(
            titulo="Equipo sin red",
            descripcion="El equipo no logra conectarse.",
            intencion=IntencionSolicitud.arreglar,
            ubicacion=_datos().ubicacion,
        )


def test_publicar_sin_categoria_deriva_por_sintoma() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    _categoria(sesion)
    hardware = CategoriaServicio(nombre="Hardware")
    sesion.add(hardware)
    salida = asyncio.run(
        publicar(
            sesion,
            cliente,
            SolicitudCrearIn(
                titulo="No enciende",
                descripcion="Dell del almacén",
                intencion=IntencionSolicitud.arreglar,
                sintoma=SintomaSolicitud.no_enciende,
                ubicacion=_UBICACION,
            ),
        )
    )
    assert salida.intencion == "arreglar"
    assert salida.sintoma == "no_enciende"
    assert salida.categoria == "Hardware"


def test_ubicacion_solicitud_expone_coords() -> None:
    from decimal import Decimal

    from app.schemas.solicitudes import UbicacionSolicitudOut

    datos = UbicacionSolicitudOut(
        id=uuid4(),
        calle_numero="Calle 1",
        colonia="Centro",
        ciudad="Tijuana",
        estado="Baja California",
        codigo_postal="22000",
        latitud=Decimal("32.514900"),
        longitud=Decimal("-117.038200"),
    )
    assert datos.latitud == pytest.approx(32.5149)
    assert datos.longitud == pytest.approx(-117.0382)
