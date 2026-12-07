"""Log de auditoría persistido en `auditoria` (D4 / RN-014)."""

from __future__ import annotations

from datetime import UTC, datetime
from uuid import UUID, uuid5

from sqlmodel import select
from sqlmodel.ext.asyncio.session import AsyncSession

from app.models.enums import CodigoMarca, etiqueta_codigo_marca
from app.models.entities import (
    Auditoria,
    DispositivoEsp32,
    PerfilCliente,
    PerfilProveedor,
    Sancion,
    Solicitud,
    TarifaAlquiler,
    TarifaTramo,
    Usuario,
)
from app.schemas.auditoria import AuditoriaEventoOut, AuditoriaListaOut

_NS_VIRTUAL = UUID("6f1b3a0e-7c2d-4e91-9a55-0c8e4d2b71aa")


async def registrar_evento(
    session: AsyncSession,
    *,
    actor_usuario_id: UUID | None,
    accion: str,
    entidad: str,
    entidad_id: UUID | None = None,
    detalle: str | None = None,
) -> Auditoria:
    fila = Auditoria(
        actor_usuario_id=actor_usuario_id,
        accion=accion,
        entidad=entidad,
        entidad_id=entidad_id,
        detalle=detalle,
        creado_en=datetime.now(UTC),
    )
    session.add(fila)
    await session.flush()
    return fila


async def listar_auditoria(
    session: AsyncSession,
    *,
    accion: str | None = None,
    entidad: str | None = None,
    limite: int = 200,
    desde: int = 0,
) -> AuditoriaListaOut:
    filas = list((await session.exec(select(Auditoria))).all())
    if not filas:
        eventos = await _reconstruir(session)
    else:
        eventos = [_out(fila) for fila in filas]
    if accion is not None:
        eventos = [evento for evento in eventos if evento.accion == accion]
    if entidad is not None:
        eventos = [evento for evento in eventos if evento.entidad == entidad]
    eventos.sort(key=lambda evento: (evento.creado_en is not None, str(evento.creado_en or "")), reverse=True)
    inicio = max(0, desde)
    fin = inicio + max(1, min(limite, 500))
    recorte = eventos[inicio:fin]
    await _enriquecer(session, recorte)
    return AuditoriaListaOut(total=len(eventos), eventos=recorte)


def _out(fila: Auditoria) -> AuditoriaEventoOut:
    return AuditoriaEventoOut(
        id=fila.id,
        actor_usuario_id=fila.actor_usuario_id,
        accion=fila.accion,
        entidad=fila.entidad,
        entidad_id=fila.entidad_id,
        detalle=fila.detalle,
        creado_en=fila.creado_en,
    )


async def _reconstruir(session: AsyncSession) -> list[AuditoriaEventoOut]:
    eventos: list[AuditoriaEventoOut] = []
    for usuario in (await session.exec(select(Usuario))).all():
        if usuario.creado_en is not None:
            eventos.append(
                AuditoriaEventoOut(
                    id=_id_virtual("alta_cuenta", usuario.id),
                    actor_usuario_id=None,
                    accion="alta_cuenta",
                    entidad="usuario",
                    entidad_id=usuario.id,
                    detalle=f"alta {usuario.tipo_cuenta.value} {usuario.correo}",
                    creado_en=_utc(usuario.creado_en),
                )
            )
        if usuario.baja_procesada_en is not None:
            eventos.append(
                AuditoriaEventoOut(
                    id=_id_virtual("baja_procesada", usuario.id),
                    actor_usuario_id=None,
                    accion="baja_procesada",
                    entidad="usuario",
                    entidad_id=usuario.id,
                    detalle="baja procesada",
                    creado_en=_utc(usuario.baja_procesada_en),
                )
            )
    for marca in (await session.exec(select(Sancion))).all():
        eventos.append(
            AuditoriaEventoOut(
                id=_id_virtual("marca", marca.id),
                actor_usuario_id=None,
                accion="marca",
                entidad="sancion",
                entidad_id=marca.id,
                detalle=f"{marca.tipo.value}:{marca.codigo.value}",
                creado_en=_utc(marca.creada_en or datetime.now(UTC)),
            )
        )
    return eventos


def _utc(valor: datetime) -> datetime:
    if valor.tzinfo is None:
        return valor.replace(tzinfo=UTC)
    return valor.astimezone(UTC)


def _id_virtual(accion: str, entidad_id: UUID) -> UUID:
    return uuid5(_NS_VIRTUAL, f"{accion}:{entidad_id}")


def _texto(valor: object | None) -> str | None:
    if valor is None:
        return None
    if hasattr(valor, "value"):
        return str(valor.value)
    if hasattr(valor, "as_tuple"):
        texto = format(valor, "f")
        if "." in texto:
            texto = texto.rstrip("0").rstrip(".")
        return texto
    texto = str(valor).strip()
    return texto or None


async def _enriquecer(session: AsyncSession, eventos: list[AuditoriaEventoOut]) -> None:
    if not eventos:
        return
    usuarios = {fila.id: fila for fila in (await session.exec(select(Usuario))).all()}
    dispositivos = {fila.id: fila for fila in (await session.exec(select(DispositivoEsp32))).all()}
    clientes = {fila.id: fila for fila in (await session.exec(select(PerfilCliente))).all()}
    proveedores = {fila.id: fila for fila in (await session.exec(select(PerfilProveedor))).all()}
    sanciones = {fila.id: fila for fila in (await session.exec(select(Sancion))).all()}
    solicitudes = {fila.id: fila for fila in (await session.exec(select(Solicitud))).all()}
    tramos = {fila.id: fila for fila in (await session.exec(select(TarifaTramo))).all()}
    alquileres = {fila.id: fila for fila in (await session.exec(select(TarifaAlquiler))).all()}
    usuario_cliente: dict[UUID, Usuario] = {}
    for usuario in usuarios.values():
        if usuario.perfil_cliente_id is not None and usuario.perfil_cliente_id not in usuario_cliente:
            usuario_cliente[usuario.perfil_cliente_id] = usuario

    for evento in eventos:
        actor = usuarios.get(evento.actor_usuario_id) if evento.actor_usuario_id else None
        if actor is not None:
            evento.actor_nombre = actor.nombre
            evento.actor_correo = actor.correo
            evento.actor_tipo = _texto(actor.tipo_cuenta)
            evento.actor_funcion = _texto(actor.funcion)
        evento.entidad_nombre = _nombre_entidad(
            evento.entidad,
            evento.entidad_id,
            usuarios=usuarios,
            usuario_cliente=usuario_cliente,
            dispositivos=dispositivos,
            clientes=clientes,
            proveedores=proveedores,
            sanciones=sanciones,
            solicitudes=solicitudes,
            tramos=tramos,
            alquileres=alquileres,
        )


def _nombre_entidad(
    entidad: str,
    entidad_id: UUID | None,
    *,
    usuarios: dict[UUID, Usuario],
    usuario_cliente: dict[UUID, Usuario],
    dispositivos: dict[UUID, DispositivoEsp32],
    clientes: dict[UUID, PerfilCliente],
    proveedores: dict[UUID, PerfilProveedor],
    sanciones: dict[UUID, Sancion],
    solicitudes: dict[UUID, Solicitud],
    tramos: dict[UUID, TarifaTramo],
    alquileres: dict[UUID, TarifaAlquiler],
) -> str | None:
    if entidad_id is None:
        return None
    if entidad == "usuario":
        usuario = usuarios.get(entidad_id)
        return usuario.nombre if usuario else None
    if entidad == "dispositivo_esp32":
        dispositivo = dispositivos.get(entidad_id)
        if dispositivo is None:
            return None
        return f"{dispositivo.nombre} · {dispositivo.identificador}"
    if entidad == "perfil_cliente":
        perfil = clientes.get(entidad_id)
        if perfil is None:
            return None
        if perfil.nombre_comercial:
            return perfil.nombre_comercial
        dueno = usuario_cliente.get(entidad_id)
        return dueno.nombre if dueno else "Persona"
    if entidad == "perfil_proveedor":
        perfil = proveedores.get(entidad_id)
        return perfil.nombre_comercial if perfil else None
    if entidad == "sancion":
        marca = sanciones.get(entidad_id)
        if marca is None:
            return None
        return _nombre_marca(marca)
    if entidad == "solicitud":
        solicitud = solicitudes.get(entidad_id)
        return solicitud.titulo if solicitud else None
    if entidad == "tarifa_tramo":
        tramo = tramos.get(entidad_id)
        if tramo is None:
            return None
        hasta = _texto(tramo.costo_hasta_mxn)
        rango = (
            f"De {_texto(tramo.costo_desde_mxn)} a {hasta} MXN"
            if hasta
            else f"Desde {_texto(tramo.costo_desde_mxn)} MXN"
        )
        return f"{rango} · {_texto(tramo.porcentaje)}%"
    if entidad == "tarifa_alquiler":
        alquiler = alquileres.get(entidad_id)
        if alquiler is None:
            return None
        return f"Alquiler del dispositivo · {_texto(alquiler.porcentaje_n)}%"
    return None


_TIPO_MARCA = {"advertencia": "Advertencia", "sancion": "Sanción"}


def _nombre_marca(marca: Sancion) -> str:
    tipo = _TIPO_MARCA.get(_texto(marca.tipo) or "", "Marca")
    codigo = _texto(marca.codigo) or ""
    try:
        etiqueta = etiqueta_codigo_marca(CodigoMarca(codigo))
    except ValueError:
        etiqueta = codigo.replace("_", " ").capitalize()
    return f"{tipo} · {etiqueta}"
