from decimal import Decimal
from uuid import UUID

from sqlmodel import select
from sqlmodel.ext.asyncio.session import AsyncSession

from app.models.entities import (
    Calificacion,
    PerfilProveedor,
    Servicio,
    Solicitud,
)
from app.models.enums import EstadoServicio, LadoCalificacion
from app.services.cobertura_proveedor import (
    categorias_del_proveedor,
    etiqueta_intencion,
    etiqueta_razon,
    hay_cobertura_para_solicitud,
    intenciones_del_proveedor,
    pares_razon_del_proveedor,
    proveedor_cubre_solicitud,
    proveedores_para_solicitud,
)


async def ids_categorias_del_proveedor(session: AsyncSession, perfil_proveedor_id: UUID) -> set[UUID]:
    from app.models.entities import CategoriaServicio, PerfilProveedorCategoria

    ids = {
        item.categoria_id
        for item in (await session.exec(select(PerfilProveedorCategoria))).all()
        if item.perfil_proveedor_id == perfil_proveedor_id
    }
    return ids


async def ficha_oferente(
    session: AsyncSession,
    *,
    perfil_proveedor_id: UUID,
    perfil_cliente_id: UUID,
    solicitud: Solicitud,
) -> dict:
    categorias = await categorias_del_proveedor(session, perfil_proveedor_id)
    intenciones = sorted(await intenciones_del_proveedor(session, perfil_proveedor_id))
    pares = sorted(await pares_razon_del_proveedor(session, perfil_proveedor_id))
    cobertura_etiquetas = [
        f"{etiqueta_intencion(i) or i}: {etiqueta_razon(i, c) or c}" for i, c in pares
    ]
    servicios = list((await session.exec(select(Servicio))).all())
    propios = [item for item in servicios if item.perfil_proveedor_id == perfil_proveedor_id]
    ids_propios = {item.id for item in propios}
    solicitudes = {item.id: item for item in (await session.exec(select(Solicitud))).all()}
    cerrados_con_cliente = sum(
        1
        for item in propios
        if item.estado == EstadoServicio.cerrado
        and solicitudes.get(item.solicitud_id) is not None
        and solicitudes[item.solicitud_id].perfil_cliente_id == perfil_cliente_id
    )
    manuales = [
        item
        for item in (await session.exec(select(Calificacion))).all()
        if item.servicio_id in ids_propios
        and item.lado == LadoCalificacion.cliente
        and not item.es_automatica
    ]
    n = len(manuales)
    promedio = None
    if n:
        suma = sum((item.valor for item in manuales), Decimal("0"))
        promedio = round(float(suma / Decimal(n)), 2)
    perfil = await session.get(PerfilProveedor, perfil_proveedor_id)
    return {
        "proveedor": perfil.nombre_comercial.strip() if perfil and perfil.nombre_comercial else "Proveedor",
        "categorias": categorias,
        "intenciones": intenciones,
        "cobertura_etiquetas": cobertura_etiquetas,
        "promedio_manual": promedio,
        "n_calificaciones_manuales": n,
        "servicios_cerrados_con_cliente": cerrados_con_cliente,
        "dirigida": solicitud.dirigida_a_perfil_proveedor_id == perfil_proveedor_id,
    }


async def hay_cobertura(session: AsyncSession, solicitud: Solicitud) -> bool:
    return await hay_cobertura_para_solicitud(session, solicitud)


async def proveedores_de_categoria(session: AsyncSession, solicitud: Solicitud) -> list[UUID]:
    return await proveedores_para_solicitud(session, solicitud)


async def proveedor_cubre(session: AsyncSession, perfil_proveedor_id: UUID, solicitud: Solicitud) -> bool:
    return await proveedor_cubre_solicitud(session, perfil_proveedor_id, solicitud)