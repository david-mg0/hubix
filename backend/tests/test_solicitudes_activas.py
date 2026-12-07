import asyncio

from decimal import Decimal

from app.models.entities import (
    CategoriaServicio,
    Cotizacion,
    Participacion,
    PerfilCliente,
    PerfilProveedor,
    Servicio,
    Solicitud,
    Usuario,
)
from app.models.enums import (
    EstadoCotizacion,
    EstadoParticipacion,
    EstadoServicio,
    EstadoSolicitud,
    FuncionProveedor,
    TipoCuenta,
    TipoPerfilCliente,
    TipoPerfilProveedor,
)
from app.services.solicitudes_activas import contar_solicitudes_activas_perfil, perfil_tiene_solicitudes_activas
from tests.sesion_memoria import SesionMemoria


def test_sin_trabajo_activo() -> None:
    sesion = SesionMemoria()
    perfil = PerfilProveedor(tipo=TipoPerfilProveedor.empresa, nombre_comercial="X", descripcion="Y")
    sesion.add(perfil)
    assert asyncio.run(perfil_tiene_solicitudes_activas(sesion, perfil_proveedor_id=perfil.id)) is False


def test_servicio_activo_cuenta() -> None:
    sesion = SesionMemoria()
    perfil_proveedor = PerfilProveedor(tipo=TipoPerfilProveedor.empresa, nombre_comercial="X", descripcion="Y")
    perfil_cliente = PerfilCliente(tipo=TipoPerfilCliente.persona)
    categoria = CategoriaServicio(nombre="Redes")
    solicitud = Solicitud(
        perfil_cliente_id=perfil_cliente.id,
        categoria_id=categoria.id,
        titulo="T",
        descripcion="D",
        estado=EstadoSolicitud.asignada,
    )
    participacion = Participacion(
        solicitud_id=solicitud.id,
        perfil_proveedor_id=perfil_proveedor.id,
        estado=EstadoParticipacion.cotizada,
    )
    cotizacion = Cotizacion(
        solicitud_id=solicitud.id,
        perfil_proveedor_id=perfil_proveedor.id,
        participacion_id=participacion.id,
        descripcion="C",
        costo_mxn=Decimal("1"),
        condiciones="OK",
        estado=EstadoCotizacion.aceptada,
    )
    servicio = Servicio(
        solicitud_id=solicitud.id,
        cotizacion_id=cotizacion.id,
        perfil_proveedor_id=perfil_proveedor.id,
        estado=EstadoServicio.pendiente,
    )
    for item in (perfil_proveedor, perfil_cliente, categoria, solicitud, participacion, cotizacion, servicio):
        sesion.add(item)
    assert asyncio.run(contar_solicitudes_activas_perfil(sesion, perfil_proveedor_id=perfil_proveedor.id)) == 1


def test_cliente_solicitud_abierta_cuenta() -> None:
    sesion = SesionMemoria()
    perfil_cliente = PerfilCliente(tipo=TipoPerfilCliente.persona)
    categoria = CategoriaServicio(nombre="Redes")
    solicitud = Solicitud(
        perfil_cliente_id=perfil_cliente.id,
        categoria_id=categoria.id,
        titulo="Abierta",
        descripcion="D",
        estado=EstadoSolicitud.abierta,
    )
    usuario = Usuario(
        nombre="Cliente",
        correo="c@example.com",
        contrasena_hash="h",
        telefono="6640000000",
        tipo_cuenta=TipoCuenta.cliente,
        perfil_cliente_id=perfil_cliente.id,
    )
    for item in (perfil_cliente, categoria, solicitud, usuario):
        sesion.add(item)
    assert asyncio.run(contar_solicitudes_activas_perfil(sesion, perfil_cliente_id=perfil_cliente.id)) == 1