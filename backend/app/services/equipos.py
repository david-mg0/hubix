from uuid import UUID

from fastapi import HTTPException, status
from sqlmodel import select
from sqlmodel.ext.asyncio.session import AsyncSession

from app.models.entities import (
    EquipoComputo,
    HistorialServicio,
    Servicio,
    Solicitud,
    SolicitudEquipo,
    Usuario,
)
from app.models.enums import (
    EstadoEquipoComputo,
    EstadoServicio,
    EstadoSolicitud,
    TipoEquipoComputo,
    estado_servicio_publico,
)
from app.schemas.equipos import EquipoDetalleOut, EquipoHistorialItem, EquipoIn, EquipoOut
from app.services.perfiles import exigir_cliente


def _out(equipo: EquipoComputo) -> EquipoOut:
    return EquipoOut(
        id=equipo.id,
        perfil_cliente_id=equipo.perfil_cliente_id,
        nombre=equipo.nombre,
        tipo=getattr(equipo, "tipo", None) or TipoEquipoComputo.otro,
        marca=getattr(equipo, "marca", None),
        modelo=getattr(equipo, "modelo", None),
        estado=equipo.estado,
    )


async def listar_equipos(
    session: AsyncSession, usuario: Usuario, *, solo_activos: bool = False
) -> list[EquipoOut]:
    perfil_id = exigir_cliente(usuario)
    filas = [
        item
        for item in (await session.exec(select(EquipoComputo))).all()
        if item.perfil_cliente_id == perfil_id
    ]
    if solo_activos:
        filas = [item for item in filas if item.estado == EstadoEquipoComputo.activo]
    filas.sort(key=lambda item: item.nombre.casefold())
    return [_out(item) for item in filas]


async def crear_equipo(session: AsyncSession, usuario: Usuario, datos: EquipoIn) -> EquipoOut:
    perfil_id = exigir_cliente(usuario)
    duplicado = next(
        (
            item
            for item in (await session.exec(select(EquipoComputo))).all()
            if item.perfil_cliente_id == perfil_id and item.nombre.casefold() == datos.nombre.casefold()
        ),
        None,
    )
    if duplicado is not None:
        raise HTTPException(status_code=status.HTTP_409_CONFLICT, detail="Ese equipo ya está registrado")
    equipo = EquipoComputo(
        perfil_cliente_id=perfil_id,
        nombre=datos.nombre,
        tipo=datos.tipo,
        marca=datos.marca,
        modelo=datos.modelo,
        estado=EstadoEquipoComputo.activo,
    )
    session.add(equipo)
    await session.flush()
    return _out(equipo)


async def borrar_equipo(session: AsyncSession, usuario: Usuario, equipo_id: UUID) -> None:
    perfil_id = exigir_cliente(usuario)
    equipo = await session.get(EquipoComputo, equipo_id)
    if equipo is None or equipo.perfil_cliente_id != perfil_id:
        raise HTTPException(status_code=status.HTTP_404_NOT_FOUND, detail="No existe ese equipo")
    if equipo.estado == EstadoEquipoComputo.en_mantenimiento:
        raise HTTPException(
            status_code=status.HTTP_409_CONFLICT,
            detail="No se puede dar de baja un equipo en mantenimiento",
        )
    if equipo.estado == EstadoEquipoComputo.inactivo:
        raise HTTPException(status_code=status.HTTP_409_CONFLICT, detail="Ese equipo ya está inactivo")
    equipo.estado = EstadoEquipoComputo.inactivo
    await session.flush()


async def mapa_equipos_por_solicitud(session: AsyncSession) -> dict[UUID, list[EquipoOut]]:
    vinculos = list((await session.exec(select(SolicitudEquipo))).all())
    equipos = {item.id: item for item in (await session.exec(select(EquipoComputo))).all()}
    resultado: dict[UUID, list[EquipoOut]] = {}
    for vinculo in vinculos:
        equipo = equipos.get(vinculo.equipo_id)
        if equipo is None:
            continue
        resultado.setdefault(vinculo.solicitud_id, []).append(_out(equipo))
    for lista in resultado.values():
        lista.sort(key=lambda item: item.nombre.casefold())
    return resultado


async def equipos_de_solicitud(session: AsyncSession, solicitud_id: UUID) -> list[EquipoOut]:
    mapa = await mapa_equipos_por_solicitud(session)
    return mapa.get(solicitud_id, [])


async def vincular_a_solicitud(
    session: AsyncSession,
    perfil_cliente_id: UUID,
    solicitud_id: UUID,
    equipo_ids: list[UUID],
) -> list[EquipoOut]:
    ids = list(dict.fromkeys(equipo_ids))
    if not ids:
        return []
    propios = {
        item.id: item
        for item in (await session.exec(select(EquipoComputo))).all()
        if item.perfil_cliente_id == perfil_cliente_id
    }
    elegidos: list[EquipoComputo] = []
    for equipo_id in ids:
        equipo = propios.get(equipo_id)
        if equipo is None:
            raise HTTPException(status_code=status.HTTP_404_NOT_FOUND, detail="No existe ese equipo")
        if equipo.estado != EstadoEquipoComputo.activo:
            raise HTTPException(
                status_code=status.HTTP_409_CONFLICT,
                detail="Solo se vinculan equipos activos",
            )
        elegidos.append(equipo)
    ocupados = await _equipos_en_solicitud_abierta(session)
    for equipo in elegidos:
        if equipo.id in ocupados:
            raise HTTPException(
                status_code=status.HTTP_409_CONFLICT,
                detail="El equipo ya está en una solicitud abierta",
            )
        equipo.estado = EstadoEquipoComputo.en_mantenimiento
        session.add(SolicitudEquipo(solicitud_id=solicitud_id, equipo_id=equipo.id))
    await session.flush()
    return [_out(item) for item in elegidos]


async def liberar_de_solicitud(session: AsyncSession, solicitud_id: UUID) -> None:
    ids = {
        vinculo.equipo_id
        for vinculo in (await session.exec(select(SolicitudEquipo))).all()
        if vinculo.solicitud_id == solicitud_id
    }
    if not ids:
        return
    for equipo in (await session.exec(select(EquipoComputo))).all():
        if equipo.id in ids and equipo.estado == EstadoEquipoComputo.en_mantenimiento:
            equipo.estado = EstadoEquipoComputo.activo
    await session.flush()


async def detalle_equipo(session: AsyncSession, usuario: Usuario, equipo_id: UUID) -> EquipoDetalleOut:
    perfil_id = exigir_cliente(usuario)
    equipo = await session.get(EquipoComputo, equipo_id)
    if equipo is None or equipo.perfil_cliente_id != perfil_id:
        raise HTTPException(status_code=status.HTTP_404_NOT_FOUND, detail="No existe ese equipo")
    vinculos = {
        item.solicitud_id
        for item in (await session.exec(select(SolicitudEquipo))).all()
        if item.equipo_id == equipo.id
    }
    solicitudes = {item.id: item for item in (await session.exec(select(Solicitud))).all() if item.id in vinculos}
    informes = {item.servicio_id: item for item in (await session.exec(select(HistorialServicio))).all()}
    historial: list[EquipoHistorialItem] = []
    for servicio in (await session.exec(select(Servicio))).all():
        solicitud = solicitudes.get(servicio.solicitud_id)
        if solicitud is None or servicio.estado != EstadoServicio.cerrado:
            continue
        informe = informes.get(servicio.id)
        historial.append(
            EquipoHistorialItem(
                servicio_id=servicio.id,
                solicitud_id=solicitud.id,
                titulo=solicitud.titulo,
                tipo_informe=informe.tipo if informe else None,
                fecha=informe.fecha if informe else servicio.creado_en,
                estado=estado_servicio_publico(servicio.estado),
            )
        )
    historial.sort(key=lambda item: (item.fecha is not None, str(item.fecha or "")), reverse=True)
    base = _out(equipo)
    return EquipoDetalleOut(**base.model_dump(), historial=historial)


async def _equipos_en_solicitud_abierta(session: AsyncSession) -> set[UUID]:
    abiertas = {
        item.id
        for item in (await session.exec(select(Solicitud))).all()
        if item.estado == EstadoSolicitud.abierta
    }
    return {
        vinculo.equipo_id
        for vinculo in (await session.exec(select(SolicitudEquipo))).all()
        if vinculo.solicitud_id in abiertas
    }
