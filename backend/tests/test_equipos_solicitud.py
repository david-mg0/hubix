import asyncio
from decimal import Decimal

import pytest
from fastapi import HTTPException

from app.models.enums import EstadoEquipoComputo, IntencionSolicitud, SintomaSolicitud, TipoHistorial
from app.schemas.equipos import EquipoIn
from app.schemas.flujo import CotizacionCrearIn, InformeIn, TecnicoIn
from app.schemas.solicitudes import SolicitudCrearIn
from app.services.cotizaciones import cotizar, elegir_cotizacion
from app.services.equipos import borrar_equipo, crear_equipo, listar_equipos
from app.services.flujo_servicios import (
    asignar_tecnico,
    cancelar_servicio,
    iniciar_servicio,
    registrar_informe,
    terminar_trabajo,
)
from app.services.solicitudes import cancelar, decidir, publicar
from tests.sesion_memoria import SesionMemoria
from tests.test_flujo_h3_h14 import _categoria, _cliente, _datos, _empresa


def _publicar_con(sesion: SesionMemoria, cliente, categoria, equipo_ids: list):
    datos = SolicitudCrearIn(
        titulo="Equipo sin red",
        descripcion="No conecta",
        categoria_id=categoria.id,
        intencion=IntencionSolicitud.arreglar,
        sintoma=SintomaSolicitud.sin_internet,
        ubicacion={
            "calle_numero": "Calle 1",
            "colonia": "Centro",
            "ciudad": "Tijuana",
            "estado": "Baja California",
            "codigo_postal": "22000",
        },
        equipo_ids=equipo_ids,
    )
    return asyncio.run(publicar(sesion, cliente, datos))


def test_alta_equipo_nace_activo() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    creado = asyncio.run(crear_equipo(sesion, cliente, EquipoIn(nombre="Laptop nueva")))
    assert creado.estado == EstadoEquipoComputo.activo
    lista = asyncio.run(listar_equipos(sesion, cliente))
    assert lista[0].estado == EstadoEquipoComputo.activo


def test_selector_solo_activos_omite_inactivo_y_mantenimiento() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    categoria = _categoria(sesion)
    activo = asyncio.run(crear_equipo(sesion, cliente, EquipoIn(nombre="PC activa")))
    inactivo = asyncio.run(crear_equipo(sesion, cliente, EquipoIn(nombre="PC baja")))
    asyncio.run(borrar_equipo(sesion, cliente, inactivo.id))
    ocupado = asyncio.run(crear_equipo(sesion, cliente, EquipoIn(nombre="PC en taller")))
    _publicar_con(sesion, cliente, categoria, [ocupado.id])

    todos = asyncio.run(listar_equipos(sesion, cliente))
    assert {item.nombre: item.estado for item in todos} == {
        "PC activa": EstadoEquipoComputo.activo,
        "PC baja": EstadoEquipoComputo.inactivo,
        "PC en taller": EstadoEquipoComputo.en_mantenimiento,
    }
    solo_activos = asyncio.run(listar_equipos(sesion, cliente, solo_activos=True))
    assert [item.id for item in solo_activos] == [activo.id]


def test_publicar_vincula_varios_y_pasa_a_mantenimiento() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    categoria = _categoria(sesion)
    uno = asyncio.run(crear_equipo(sesion, cliente, EquipoIn(nombre="NAS")))
    dos = asyncio.run(crear_equipo(sesion, cliente, EquipoIn(nombre="Switch")))
    solicitud = _publicar_con(sesion, cliente, categoria, [uno.id, dos.id])
    assert {eq.nombre for eq in solicitud.equipos} == {"NAS", "Switch"}
    assert all(eq.estado == EstadoEquipoComputo.en_mantenimiento for eq in solicitud.equipos)
    lista = asyncio.run(listar_equipos(sesion, cliente))
    assert {item.estado for item in lista} == {EstadoEquipoComputo.en_mantenimiento}


def test_no_vincula_inactivo() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    categoria = _categoria(sesion)
    equipo = asyncio.run(crear_equipo(sesion, cliente, EquipoIn(nombre="Vieja")))
    asyncio.run(borrar_equipo(sesion, cliente, equipo.id))
    with pytest.raises(HTTPException) as error:
        _publicar_con(sesion, cliente, categoria, [equipo.id])
    assert error.value.status_code == 409
    assert "activo" in error.value.detail.lower()


def test_equipo_en_una_sola_solicitud_abierta() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    categoria = _categoria(sesion)
    equipo = asyncio.run(crear_equipo(sesion, cliente, EquipoIn(nombre="Router")))
    _publicar_con(sesion, cliente, categoria, [equipo.id])
    with pytest.raises(HTTPException) as error:
        _publicar_con(sesion, cliente, categoria, [equipo.id])
    assert error.value.status_code == 409
    detalle = error.value.detail.lower()
    assert "activo" in detalle or "abierta" in detalle or "mantenimiento" in detalle


def test_cancelar_solicitud_devuelve_equipos_a_activo() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    categoria = _categoria(sesion)
    equipo = asyncio.run(crear_equipo(sesion, cliente, EquipoIn(nombre="Impresora")))
    solicitud = _publicar_con(sesion, cliente, categoria, [equipo.id])
    cancelada = asyncio.run(cancelar(sesion, cliente, solicitud.id))
    assert cancelada.equipos[0].estado == EstadoEquipoComputo.activo
    lista = asyncio.run(listar_equipos(sesion, cliente))
    assert lista[0].estado == EstadoEquipoComputo.activo


def test_completar_servicio_devuelve_equipos_a_activo() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    empresa, tecnico = _empresa(sesion)
    categoria = _categoria(sesion)
    equipo = asyncio.run(crear_equipo(sesion, cliente, EquipoIn(nombre="Servidor")))
    solicitud = _publicar_con(sesion, cliente, categoria, [equipo.id])
    asyncio.run(decidir(sesion, empresa, solicitud.id, aceptar=True))
    cotizacion = asyncio.run(
        cotizar(
            sesion,
            empresa,
            solicitud.id,
            CotizacionCrearIn(descripcion="A", costo_mxn=Decimal("10"), condiciones="ok"),
        )
    )
    servicio = asyncio.run(elegir_cotizacion(sesion, cliente, cotizacion.id))
    asyncio.run(asignar_tecnico(sesion, empresa, servicio.id, TecnicoIn(tecnico_usuario_id=tecnico.id)))
    asyncio.run(iniciar_servicio(sesion, tecnico, servicio.id))
    asyncio.run(terminar_trabajo(sesion, tecnico, servicio.id))
    asyncio.run(
        registrar_informe(
            sesion,
            tecnico,
            servicio.id,
            InformeIn(descripcion="Listo", tipo=TipoHistorial.mantenimiento),
        )
    )
    lista = asyncio.run(listar_equipos(sesion, cliente))
    assert lista[0].estado == EstadoEquipoComputo.activo


def test_cancelar_servicio_tambien_libera_equipos() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    empresa, _tecnico = _empresa(sesion)
    categoria = _categoria(sesion)
    equipo = asyncio.run(crear_equipo(sesion, cliente, EquipoIn(nombre="AP")))
    solicitud = _publicar_con(sesion, cliente, categoria, [equipo.id])
    asyncio.run(decidir(sesion, empresa, solicitud.id, aceptar=True))
    cotizacion = asyncio.run(
        cotizar(
            sesion,
            empresa,
            solicitud.id,
            CotizacionCrearIn(descripcion="A", costo_mxn=Decimal("10"), condiciones="ok"),
        )
    )
    servicio = asyncio.run(elegir_cotizacion(sesion, cliente, cotizacion.id))
    asyncio.run(cancelar_servicio(sesion, cliente, servicio.id))
    lista = asyncio.run(listar_equipos(sesion, cliente))
    assert lista[0].estado == EstadoEquipoComputo.activo


def test_no_da_de_baja_equipo_en_mantenimiento() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    categoria = _categoria(sesion)
    equipo = asyncio.run(crear_equipo(sesion, cliente, EquipoIn(nombre="Laptop")))
    _publicar_con(sesion, cliente, categoria, [equipo.id])
    with pytest.raises(HTTPException) as error:
        asyncio.run(borrar_equipo(sesion, cliente, equipo.id))
    assert error.value.status_code == 409


def test_no_vincula_equipo_ajeno() -> None:
    sesion = SesionMemoria()
    dueño = _cliente(sesion)
    from app.models.entities import PerfilCliente, Usuario
    from app.models.enums import TipoCuenta, TipoPerfilCliente

    perfil = PerfilCliente(tipo=TipoPerfilCliente.persona)
    otro = Usuario(
        nombre="Otra",
        correo="otra2@example.com",
        contrasena_hash="h",
        telefono="3",
        tipo_cuenta=TipoCuenta.cliente,
        perfil_cliente_id=perfil.id,
    )
    sesion.add(perfil)
    sesion.add(otro)
    categoria = _categoria(sesion)
    equipo = asyncio.run(crear_equipo(sesion, dueño, EquipoIn(nombre="NAS ajeno")))
    with pytest.raises(HTTPException) as error:
        _publicar_con(sesion, otro, categoria, [equipo.id])
    assert error.value.status_code in {404, 409}


def test_publicar_sin_equipos_sigue_permitido() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    categoria = _categoria(sesion)
    solicitud = asyncio.run(publicar(sesion, cliente, _datos(categoria)))
    assert solicitud.equipos == []


def test_alta_en_flujo_no_nace_en_mantenimiento() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    creado = asyncio.run(crear_equipo(sesion, cliente, EquipoIn(nombre="Recién dado de alta")))
    assert creado.estado == EstadoEquipoComputo.activo
    assert creado.estado != EstadoEquipoComputo.en_mantenimiento
