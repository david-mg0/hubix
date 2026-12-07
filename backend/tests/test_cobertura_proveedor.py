import asyncio

import pytest
from pydantic import ValidationError

from app.models.entities import PerfilProveedorCategoria, PerfilProveedorIntencion, PerfilProveedorRazon
from app.models.enums import IntencionSolicitud, SintomaSolicitud, TipoPerfilProveedor
from app.schemas.auth import RegistroProveedor
from app.services.cobertura_proveedor import CoberturaProveedorIn, ProveedorRazonIn
from app.services.registro import registrar_proveedor
from app.services.solicitudes import mercado
from app.services.solicitudes import PERFIL_FILTRO
from tests.sesion_memoria import SesionMemoria
from tests.test_flujo_h3_h14 import _categoria, _cliente, _datos, _empresa
from tests.test_intermediacion_p0_p1 import _vincular_categoria
from tests.test_registro_n7 import _admin

_UBICACION = {
    "calle_numero": "Calle 1",
    "colonia": "Centro",
    "ciudad": "Tijuana",
    "estado": "Baja California",
    "codigo_postal": "22000",
}


def _cobertura_proveedor(sesion: SesionMemoria, perfil_id, pares: list[tuple[str, str]]) -> None:
    intenciones = {intencion for intencion, _ in pares}
    for intencion in intenciones:
        sesion.add(PerfilProveedorIntencion(perfil_proveedor_id=perfil_id, intencion=intencion))
    for intencion, codigo in pares:
        sesion.add(PerfilProveedorRazon(perfil_proveedor_id=perfil_id, intencion=intencion, razon=codigo))


def test_registro_proveedor_exige_cobertura() -> None:
    with pytest.raises(ValidationError):
        RegistroProveedor(
            nombre="Luis",
            correo="luis@example.com",
            contrasena="secreta123",
            telefono="6641234567",
            tipo="empresa",
            nombre_comercial="Norte",
            descripcion="Redes",
            cobertura=CoberturaProveedorIn(
                intenciones=["instalar"],
                razones=[ProveedorRazonIn(intencion="arreglar", codigo="no_enciende")],
            ),
        )


def test_mercado_instalar_red_no_mezcla_arreglar() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    empresa, _ = _empresa(sesion)
    redes = _categoria(sesion)
    hardware = type(redes)(nombre="Hardware")
    sesion.add(hardware)
    _cobertura_proveedor(sesion, empresa.perfil_proveedor_id, [("instalar", "red")])
    asyncio.run(
        __import__("app.services.solicitudes", fromlist=["publicar"]).publicar(
            sesion,
            cliente,
            __import__("app.schemas.solicitudes", fromlist=["SolicitudCrearIn"]).SolicitudCrearIn(
                titulo="PC rota",
                descripcion="No enciende",
                categoria_id=hardware.id,
                intencion=IntencionSolicitud.arreglar,
                sintoma=SintomaSolicitud.no_enciende,
                ubicacion=_UBICACION,
            ),
        )
    )
    asyncio.run(
        __import__("app.services.solicitudes", fromlist=["publicar"]).publicar(
            sesion,
            cliente,
            __import__("app.schemas.solicitudes", fromlist=["SolicitudCrearIn"]).SolicitudCrearIn(
                titulo="Red nueva",
                descripcion="Instalar",
                categoria_id=redes.id,
                intencion=IntencionSolicitud.instalar,
                sintoma="red",
                ubicacion=_UBICACION,
            ),
        )
    )
    todas, _ = asyncio.run(mercado(sesion, empresa))
    assert len(todas) == 2
    filtradas, _ = asyncio.run(mercado(sesion, empresa, intenciones=["instalar"], sintomas=["red"]))
    assert len(filtradas) == 1
    assert filtradas[0].intencion == "instalar"
    assert filtradas[0].sintoma == "red"
    assert filtradas[0].cubre is True


def test_mercado_perfil_vacio_no_rompe_filtro() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    empresa, _ = _empresa(sesion)
    categoria = _categoria(sesion)
    _vincular_categoria(sesion, empresa.perfil_proveedor_id, categoria.id)
    asyncio.run(__import__("app.services.solicitudes", fromlist=["publicar"]).publicar(sesion, cliente, _datos(categoria)))
    lista, avisos = asyncio.run(mercado(sesion, empresa, intenciones=[PERFIL_FILTRO]))
    assert len(lista) == 1
    assert avisos


def test_alta_persiste_cobertura() -> None:
    sesion = SesionMemoria()
    admin = _admin(sesion)
    usuario = asyncio.run(
        registrar_proveedor(
            sesion,
            RegistroProveedor(
                nombre="Ana",
                correo="ana-cob@example.com",
                contrasena="secreta123",
                telefono="6641234567",
                tipo=TipoPerfilProveedor.empresa,
                nombre_comercial="Cobertura",
                descripcion="Campo",
                cobertura=CoberturaProveedorIn(
                    intenciones=["arreglar"],
                    razones=[ProveedorRazonIn(intencion="arreglar", codigo="lento")],
                ),
            ),
            admin,
        )
    )
    perfil_id = usuario.perfil_proveedor_id
    assert perfil_id is not None
    intenciones = [i for i in sesion.listas[PerfilProveedorIntencion] if i.perfil_proveedor_id == perfil_id]
    razones = [r for r in sesion.listas[PerfilProveedorRazon] if r.perfil_proveedor_id == perfil_id]
    categorias = [c for c in sesion.listas[PerfilProveedorCategoria] if c.perfil_proveedor_id == perfil_id]
    assert len(intenciones) == 1
    assert len(razones) == 1
    assert len(categorias) >= 1