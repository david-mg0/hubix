from datetime import UTC, datetime, timedelta
from decimal import Decimal
from uuid import UUID

from sqlmodel import select
from sqlmodel.ext.asyncio.session import AsyncSession

from app.models.entities import (
    Calificacion,
    Cotizacion,
    Participacion,
    PerfilProveedor,
    Reclamacion,
    Sancion,
    Servicio,
    Solicitud,
    Usuario,
)
from app.models.enums import (
    EstadoCotizacion,
    EstadoParticipacion,
    EstadoReclamacion,
    EstadoServicio,
    EstadoSolicitud,
    LadoCalificacion,
)
from app.schemas.tablero import CoberturaDemandaParItem, KpisTableroProveedor, TableroProveedorOut
from app.services.clasificacion import etiqueta_intencion, etiqueta_razon
from app.services.cobertura_proveedor import pares_razon_del_proveedor
from app.services.confianza import proveedor_cubre
from app.services import solicitudes as solicitudes_srv
from app.services.tablero_inicio import asegurar_utc as _asegurar_utc


async def obtener_tablero_proveedor(  # tablero del perfil proveedor (administrativo)
    session: AsyncSession,
    usuario: Usuario,
    perfil_proveedor_id: UUID,
) -> TableroProveedorOut:
    await solicitudes_srv.vencer_aceptadas(session)
    ahora = datetime.now(UTC)

    perfil = await session.get(PerfilProveedor, perfil_proveedor_id)
    bloqueado = bool(perfil.bloqueado) if perfil else False
    conteo_marcas = perfil.conteo_marcas if perfil else 0
    en_riesgo = not bloqueado and conteo_marcas == 2

    solicitudes_mercado, _ = await solicitudes_srv.mercado(session, usuario)
    mercado_visible = len(solicitudes_mercado)
    lista_por_cotizar = await solicitudes_srv.por_cotizar(session, usuario)
    cuenta_por_cotizar = sum(
        1 for item in lista_por_cotizar if item.participacion_estado == EstadoParticipacion.aceptada
    )
    cotizaciones_en_espera = sum(
        1 for item in lista_por_cotizar if item.participacion_estado == EstadoParticipacion.cotizada
    )

    participaciones = [
        item
        for item in (await session.exec(select(Participacion))).all()
        if item.perfil_proveedor_id == perfil_proveedor_id
    ]
    participaciones_rechazadas = sum(1 for p in participaciones if p.estado == EstadoParticipacion.rechazada)
    participaciones_vencidas = sum(1 for p in participaciones if p.estado == EstadoParticipacion.vencida)
    participaciones_retiradas = sum(1 for p in participaciones if p.estado == EstadoParticipacion.retirada)
    participaciones_aceptadas_abiertas = sum(
        1 for p in participaciones if p.estado == EstadoParticipacion.aceptada
    )

    participaciones_en_plazo = 0
    participaciones_por_vencer_6h = 0
    vencimientos_24h = participaciones_vencidas
    for part in participaciones:
        if part.estado != EstadoParticipacion.aceptada:
            continue
        participaciones_en_plazo += 1
        aceptada_en = _asegurar_utc(part.aceptada_en, ahora)
        restantes_h = ((aceptada_en + timedelta(hours=24)) - ahora).total_seconds() / 3600
        if restantes_h <= 6:
            participaciones_por_vencer_6h += 1

    cotizaciones = [
        item
        for item in (await session.exec(select(Cotizacion))).all()
        if item.perfil_proveedor_id == perfil_proveedor_id
    ]
    cotizaciones_enviadas_activas = 0
    cotizaciones_aceptadas = 0
    cotizaciones_rechazadas = 0
    cotizaciones_descartadas = 0
    for cot in cotizaciones:
        if cot.estado == EstadoCotizacion.enviada:
            sol = await session.get(Solicitud, cot.solicitud_id)
            if sol and sol.estado == EstadoSolicitud.abierta:
                cotizaciones_enviadas_activas += 1
        elif cot.estado == EstadoCotizacion.aceptada:
            cotizaciones_aceptadas += 1
        elif cot.estado == EstadoCotizacion.rechazada:
            cotizaciones_rechazadas += 1
        elif cot.estado == EstadoCotizacion.descartada:
            cotizaciones_descartadas += 1

    servicios = [
        item
        for item in (await session.exec(select(Servicio))).all()
        if item.perfil_proveedor_id == perfil_proveedor_id
    ]
    servicio_ids = {s.id for s in servicios}
    servicios_sin_tecnico = 0
    servicios_en_curso = 0
    servicios_pendiente_historial = 0
    servicios_cerrados = 0
    servicios_cancelados = 0
    for srv in servicios:
        if srv.estado == EstadoServicio.cerrado:
            servicios_cerrados += 1
        elif srv.estado == EstadoServicio.cancelado:
            servicios_cancelados += 1
        elif srv.estado == EstadoServicio.en_curso:
            servicios_en_curso += 1
        elif srv.estado == EstadoServicio.pendiente_historial:
            servicios_pendiente_historial += 1
        elif srv.estado == EstadoServicio.pendiente and srv.tecnico_usuario_id is None:
            servicios_sin_tecnico += 1
    servicios_activos = sum(
        1
        for srv in servicios
        if srv.estado
        in (
            EstadoServicio.pendiente,
            EstadoServicio.en_curso,
            EstadoServicio.pendiente_historial,
        )
    )

    calificaciones = [
        item
        for item in (await session.exec(select(Calificacion))).all()
        if item.servicio_id in servicio_ids and item.lado == LadoCalificacion.cliente
    ]
    calificaciones_totales = len(calificaciones)
    calificaciones_manuales = sum(1 for c in calificaciones if not c.es_automatica)
    calificaciones_automaticas_45 = sum(
        1 for c in calificaciones if c.es_automatica and float(c.valor) >= 4.5
    )
    calificaciones_bajas = sum(1 for c in calificaciones if float(c.valor) < 2)
    promedio_calificacion = None
    if calificaciones_manuales:
        suma = sum((c.valor for c in calificaciones if not c.es_automatica), Decimal("0"))
        promedio_calificacion = round(float(suma / Decimal(calificaciones_manuales)), 2)

    reclamaciones = [
        item
        for item in (await session.exec(select(Reclamacion))).all()
        if item.servicio_id in servicio_ids
    ]
    reclamaciones_abiertas = sum(1 for r in reclamaciones if r.estado == EstadoReclamacion.abierta)
    reclamaciones_totales = len(reclamaciones)

    marcas_totales = sum(
        1
        for item in (await session.exec(select(Sancion))).all()
        if item.perfil_proveedor_id == perfil_proveedor_id
    )

    pares_atiende = set(await pares_razon_del_proveedor(session, perfil_proveedor_id))
    solicitudes_abiertas = [
        s for s in (await session.exec(select(Solicitud))).all() if s.estado == EstadoSolicitud.abierta
    ]
    demanda_por_par: dict[tuple[str, str], int] = {}
    propias_en_curso = {
        p.solicitud_id
        for p in participaciones
        if p.estado not in {EstadoParticipacion.pendiente, EstadoParticipacion.rechazada}
    }
    for sol in solicitudes_abiertas:
        if sol.id in propias_en_curso:
            continue
        codigo = (sol.sintoma or "").strip()
        if not codigo:
            continue
        intencion = (sol.intencion or "arreglar").strip()
        dirigida_aqui = sol.dirigida_a_perfil_proveedor_id == perfil_proveedor_id
        if sol.dirigida_a_perfil_proveedor_id not in (None, perfil_proveedor_id) and not dirigida_aqui:
            continue
        if not dirigida_aqui and not await proveedor_cubre(session, perfil_proveedor_id, sol):
            continue
        clave = (intencion, codigo)
        demanda_por_par[clave] = demanda_por_par.get(clave, 0) + 1

    pares_vistos = pares_atiende | set(demanda_por_par)
    cobertura_pares: list[CoberturaDemandaParItem] = []
    for intencion, codigo in pares_vistos:
        demanda = demanda_por_par.get((intencion, codigo), 0)
        atiende = (intencion, codigo) in pares_atiende
        etiqueta = (
            f"{etiqueta_intencion(intencion) or intencion} · {etiqueta_razon(intencion, codigo) or codigo}"
        )
        cobertura_pares.append(
            CoberturaDemandaParItem(
                intencion=intencion,
                codigo=codigo,
                etiqueta=etiqueta,
                atiende=atiende,
                demanda_abierta=demanda,
                sin_atender=demanda > 0 and not atiende,
            )
        )
    cobertura_pares.sort(
        key=lambda p: (not p.sin_atender, -p.demanda_abierta, p.etiqueta.casefold())
    )

    kpis = KpisTableroProveedor(
        mercado_visible=mercado_visible,
        pendientes_sin_cotizar=cuenta_por_cotizar,
        cotizaciones_en_espera=cotizaciones_en_espera,
        participaciones_aceptadas_abiertas=participaciones_aceptadas_abiertas,
        participaciones_rechazadas=participaciones_rechazadas,
        participaciones_vencidas=participaciones_vencidas,
        participaciones_retiradas=participaciones_retiradas,
        participaciones_en_plazo=participaciones_en_plazo,
        participaciones_por_vencer_6h=participaciones_por_vencer_6h,
        cotizaciones_enviadas_activas=cotizaciones_enviadas_activas,
        cotizaciones_aceptadas=cotizaciones_aceptadas,
        cotizaciones_rechazadas=cotizaciones_rechazadas,
        cotizaciones_descartadas=cotizaciones_descartadas,
        servicios_activos=servicios_activos,
        servicios_sin_tecnico=servicios_sin_tecnico,
        servicios_en_curso=servicios_en_curso,
        servicios_pendiente_historial=servicios_pendiente_historial,
        servicios_cerrados=servicios_cerrados,
        servicios_cancelados=servicios_cancelados,
        promedio_calificacion=promedio_calificacion,
        calificaciones_totales=calificaciones_totales,
        calificaciones_manuales=calificaciones_manuales,
        calificaciones_automaticas_45=calificaciones_automaticas_45,
        calificaciones_bajas=calificaciones_bajas,
        reclamaciones_abiertas=reclamaciones_abiertas,
        reclamaciones_totales=reclamaciones_totales,
        marcas_totales=marcas_totales,
        bloqueado=bloqueado,
        en_riesgo=en_riesgo,
        vencimientos_24h=vencimientos_24h,
    )
    return TableroProveedorOut(kpis=kpis, cobertura_pares=cobertura_pares)