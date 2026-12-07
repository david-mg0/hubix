"""Solicitudes de servicio no cerradas ni canceladas que bloquean cambios de perfil."""
from uuid import UUID

from sqlmodel import select
from sqlmodel.ext.asyncio.session import AsyncSession

from app.models.entities import Cotizacion, Participacion, Servicio, Solicitud
from app.models.enums import (
    EstadoCotizacion,
    EstadoParticipacion,
    EstadoServicio,
    EstadoSolicitud,
)

# RN / ADR-006: activa = abierta o asignada (no cancelada ni cerrada).
ESTADOS_SOLICITUD_ACTIVA = frozenset({EstadoSolicitud.abierta, EstadoSolicitud.asignada})

# Servicio activo: pendiente, en_curso o pendiente_informe (pendiente_historial).
ESTADOS_SERVICIO_ACTIVO = frozenset(
    {EstadoServicio.pendiente, EstadoServicio.en_curso, EstadoServicio.pendiente_historial}
)

_PARTICIPACION_EN_FLUJO = frozenset({EstadoParticipacion.aceptada, EstadoParticipacion.cotizada})
_COTIZACION_VIGENTE = frozenset({EstadoCotizacion.enviada, EstadoCotizacion.aceptada})

MOTIVO_SOLICITUDES_ACTIVAS = (
    "Hay solicitudes de servicio activas en este perfil. "
    "Ciérralas o espera a que terminen antes de pedir el cambio de tipo de cuenta."
)


async def contar_solicitudes_activas_perfil(
    session: AsyncSession,
    *,
    perfil_proveedor_id: UUID | None = None,
    perfil_cliente_id: UUID | None = None,
) -> int:
    ids: set[UUID] = set()
    solicitudes = list((await session.exec(select(Solicitud))).all())
    activas = {s.id: s for s in solicitudes if s.estado in ESTADOS_SOLICITUD_ACTIVA}

    if perfil_cliente_id is not None:
        for sol in activas.values():
            if sol.perfil_cliente_id == perfil_cliente_id:
                ids.add(sol.id)

    if perfil_proveedor_id is not None:
        for srv in (await session.exec(select(Servicio))).all():
            if srv.perfil_proveedor_id == perfil_proveedor_id and srv.estado in ESTADOS_SERVICIO_ACTIVO:
                if srv.solicitud_id in activas:
                    ids.add(srv.solicitud_id)

        for cot in (await session.exec(select(Cotizacion))).all():
            if cot.perfil_proveedor_id != perfil_proveedor_id or cot.estado not in _COTIZACION_VIGENTE:
                continue
            if cot.solicitud_id in activas:
                ids.add(cot.solicitud_id)

        for par in (await session.exec(select(Participacion))).all():
            if par.perfil_proveedor_id != perfil_proveedor_id or par.estado not in _PARTICIPACION_EN_FLUJO:
                continue
            sol = activas.get(par.solicitud_id)
            if sol is not None and sol.estado == EstadoSolicitud.abierta:
                ids.add(sol.id)

    return len(ids)


async def perfil_tiene_solicitudes_activas(
    session: AsyncSession,
    *,
    perfil_proveedor_id: UUID | None = None,
    perfil_cliente_id: UUID | None = None,
) -> bool:
    total = await contar_solicitudes_activas_perfil(
        session,
        perfil_proveedor_id=perfil_proveedor_id,
        perfil_cliente_id=perfil_cliente_id,
    )
    return total > 0