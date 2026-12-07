"""Cobertura del proveedor por intención + razón/síntoma y categorías derivadas."""

from __future__ import annotations

from uuid import UUID

from fastapi import HTTPException, status
from pydantic import BaseModel, Field, field_validator, model_validator
from sqlmodel import select
from sqlmodel.ext.asyncio.session import AsyncSession

from app.models.categorias import CATEGORIAS_SERVICIO
from app.models.entities import (
    CategoriaServicio,
    PerfilProveedor,
    PerfilProveedorCategoria,
    PerfilProveedorIntencion,
    PerfilProveedorRazon,
    Solicitud,
)
from app.models.enums import IntencionSolicitud
from app.services.clasificacion import (
    CATEGORIA_PARAGUAS,
    categoria_sugerida,
    es_clasificacion_pendiente,
    etiqueta_intencion,
    etiqueta_razon,
    razones_de,
)

# Mapeo usado en migración/seed cuando solo hay categorías viejas:
# Hardware→arreglar+no_enciende; Software→arreglar+lento+error_pantalla;
# Redes→arreglar+sin_internet e instalar+red; Ciberseguridad→arreglar+virus y asesoria+seguridad;
# Soporte técnico→arreglar+no_seguro.
MAPEO_CATEGORIA_A_PARES: dict[str, list[tuple[str, str]]] = {
    "Hardware": [("arreglar", "no_enciende")],
    "Software": [("arreglar", "lento"), ("arreglar", "error_pantalla")],
    "Redes": [("arreglar", "sin_internet"), ("instalar", "red")],
    "Ciberseguridad": [("arreglar", "virus"), ("asesoria", "seguridad")],
    CATEGORIA_PARAGUAS: [("arreglar", "no_seguro")],
}

_INTENCIONES_VALIDAS = frozenset(item.value for item in IntencionSolicitud)
_CODIGOS_PENDIENTES_ARREGLO = frozenset({"no_seguro"})
_CODIGOS_PENDIENTES_OTROS = frozenset({"otro"})


class ProveedorRazonIn(BaseModel):
    intencion: str
    codigo: str

    @field_validator("intencion")
    @classmethod
    def _intencion(cls, value: str) -> str:
        limpio = value.strip()
        if limpio not in _INTENCIONES_VALIDAS:
            raise ValueError("Intención no válida")
        return limpio

    @field_validator("codigo")
    @classmethod
    def _codigo(cls, value: str) -> str:
        limpio = value.strip()
        if not limpio:
            raise ValueError("El código de razón es obligatorio")
        return limpio


class CoberturaProveedorIn(BaseModel):
    intenciones: list[str] = Field(min_length=1)
    razones: list[ProveedorRazonIn] = Field(min_length=1)

    @field_validator("intenciones")
    @classmethod
    def _intenciones(cls, value: list[str]) -> list[str]:
        vistas: set[str] = set()
        limpias: list[str] = []
        for item in value:
            clave = item.strip()
            if clave not in _INTENCIONES_VALIDAS:
                raise ValueError("Intención no válida")
            if clave in vistas:
                continue
            vistas.add(clave)
            limpias.append(clave)
        if not limpias:
            raise ValueError("Indica al menos un tipo de trabajo")
        return limpias

    @model_validator(mode="after")
    def _razones_coherentes(self) -> "CoberturaProveedorIn":
        permitidas = set(self.intenciones)
        vistas: set[tuple[str, str]] = set()
        for item in self.razones:
            if item.intencion not in permitidas:
                raise ValueError("Hay una razón de un tipo de trabajo que no marcaste")
            if item.codigo not in razones_de(item.intencion):
                raise ValueError("Razón o síntoma no válido para ese tipo de trabajo")
            par = (item.intencion, item.codigo)
            if par in vistas:
                continue
            vistas.add(par)
        if not vistas:
            raise ValueError("Indica al menos un síntoma o encargo")
        return self


class ProveedorRazonOut(BaseModel):
    intencion: str
    codigo: str
    etiqueta_intencion: str
    etiqueta_razon: str


class PerfilProveedorCoberturaOut(BaseModel):
    perfil_proveedor_id: UUID
    nombre_comercial: str
    descripcion: str
    intenciones: list[str]
    razones: list[ProveedorRazonOut]
    categorias_derivadas: list[str]


class EditarPerfilProveedorIn(BaseModel):
    nombre_comercial: str | None = None
    descripcion: str | None = None
    cobertura: CoberturaProveedorIn

    @field_validator("nombre_comercial", "descripcion")
    @classmethod
    def _texto_opcional(cls, value: str | None) -> str | None:
        if value is None:
            return None
        limpio = value.strip()
        return limpio or None


def pares_desde_categorias(categorias: list[str]) -> tuple[list[str], list[tuple[str, str]]]:
    intenciones: set[str] = set()
    pares: list[tuple[str, str]] = []
    vistos: set[tuple[str, str]] = set()
    for nombre in categorias:
        for intencion, codigo in MAPEO_CATEGORIA_A_PARES.get(nombre, []):
            intenciones.add(intencion)
            par = (intencion, codigo)
            if par not in vistos:
                vistos.add(par)
                pares.append(par)
    return sorted(intenciones), pares


def categorias_derivadas_de_pares(pares: list[tuple[str, str]]) -> list[str]:
    nombres: set[str] = set()
    solo_pendiente = True
    for intencion, codigo in pares:
        if codigo not in _CODIGOS_PENDIENTES_ARREGLO | _CODIGOS_PENDIENTES_OTROS:
            solo_pendiente = False
        sugerida = categoria_sugerida(intencion, codigo)
        if sugerida:
            nombres.add(sugerida)
    if not nombres or solo_pendiente:
        nombres.add(CATEGORIA_PARAGUAS)
    canon = {n.casefold(): n for n in CATEGORIAS_SERVICIO}
    resultado = [canon.get(n.casefold(), n) for n in nombres]
    resultado.sort(key=lambda item: item.casefold())
    return resultado


def cubre_solicitud(
    intenciones: set[str],
    pares: set[tuple[str, str]],
    solicitud: Solicitud,
) -> bool:
    sol_int = solicitud.intencion or IntencionSolicitud.arreglar.value
    sol_codigo = (solicitud.sintoma or "").strip()
    pendiente = es_clasificacion_pendiente(
        sol_codigo or None,
        solicitud.clasificacion_pendiente,
        sol_int,
    )
    if pendiente:
        return sol_int in intenciones
    if not sol_codigo:
        return False
    return (sol_int, sol_codigo) in pares


async def intenciones_del_proveedor(session: AsyncSession, perfil_proveedor_id: UUID) -> set[str]:
    return {
        item.intencion
        for item in (await session.exec(select(PerfilProveedorIntencion))).all()
        if item.perfil_proveedor_id == perfil_proveedor_id
    }


async def pares_razon_del_proveedor(session: AsyncSession, perfil_proveedor_id: UUID) -> set[tuple[str, str]]:
    return {
        (item.intencion, item.razon)
        for item in (await session.exec(select(PerfilProveedorRazon))).all()
        if item.perfil_proveedor_id == perfil_proveedor_id
    }


async def proveedor_cubre_solicitud(session: AsyncSession, perfil_proveedor_id: UUID, solicitud: Solicitud) -> bool:
    intenciones = await intenciones_del_proveedor(session, perfil_proveedor_id)
    pares = await pares_razon_del_proveedor(session, perfil_proveedor_id)
    if intenciones or pares:
        return cubre_solicitud(intenciones, pares, solicitud)
    # Compatibilidad: perfiles sin filas nuevas (tests viejos) siguen por categoría N:M.
    cubiertas = {
        item.categoria_id
        for item in (await session.exec(select(PerfilProveedorCategoria))).all()
        if item.perfil_proveedor_id == perfil_proveedor_id
    }
    return solicitud.categoria_id in cubiertas


async def proveedores_para_solicitud(session: AsyncSession, solicitud: Solicitud) -> list[UUID]:
    from app.models.entities import PerfilProveedor

    activos = {
        item.id
        for item in (await session.exec(select(PerfilProveedor))).all()
        if not item.bloqueado
    }
    resultado: list[UUID] = []
    vistos: set[UUID] = set()
    for perfil in (await session.exec(select(PerfilProveedor))).all():
        if perfil.id not in activos:
            continue
        if not await proveedor_cubre_solicitud(session, perfil.id, solicitud):
            continue
        if perfil.id in vistos:
            continue
        vistos.add(perfil.id)
        resultado.append(perfil.id)
    return resultado


async def hay_cobertura_para_solicitud(session: AsyncSession, solicitud: Solicitud) -> bool:
    return bool(await proveedores_para_solicitud(session, solicitud))


async def leer_cobertura_proveedor(session: AsyncSession, perfil_proveedor_id: UUID) -> PerfilProveedorCoberturaOut:
    perfil = await session.get(PerfilProveedor, perfil_proveedor_id)
    if perfil is None:
        raise HTTPException(status_code=status.HTTP_404_NOT_FOUND, detail="Perfil proveedor no encontrado")
    intenciones = sorted(
        {
            item.intencion
            for item in (await session.exec(select(PerfilProveedorIntencion))).all()
            if item.perfil_proveedor_id == perfil_proveedor_id
        },
        key=lambda item: item,
    )
    razones_raw = [
        (item.intencion, item.razon)
        for item in (await session.exec(select(PerfilProveedorRazon))).all()
        if item.perfil_proveedor_id == perfil_proveedor_id
    ]
    razones = [
        ProveedorRazonOut(
            intencion=intencion,
            codigo=codigo,
            etiqueta_intencion=etiqueta_intencion(intencion) or intencion,
            etiqueta_razon=etiqueta_razon(intencion, codigo) or codigo,
        )
        for intencion, codigo in sorted(razones_raw, key=lambda par: (par[0], par[1]))
    ]
    categorias = await categorias_del_proveedor(session, perfil_proveedor_id)
    return PerfilProveedorCoberturaOut(
        perfil_proveedor_id=perfil.id,
        nombre_comercial=perfil.nombre_comercial,
        descripcion=perfil.descripcion,
        intenciones=intenciones,
        razones=razones,
        categorias_derivadas=categorias,
    )


async def guardar_cobertura_proveedor(
    session: AsyncSession,
    perfil_proveedor_id: UUID,
    datos: CoberturaProveedorIn,
) -> None:
    for item in list((await session.exec(select(PerfilProveedorIntencion))).all()):
        if item.perfil_proveedor_id == perfil_proveedor_id:
            await session.delete(item)
    for item in list((await session.exec(select(PerfilProveedorRazon))).all()):
        if item.perfil_proveedor_id == perfil_proveedor_id:
            await session.delete(item)
    for intencion in datos.intenciones:
        session.add(PerfilProveedorIntencion(perfil_proveedor_id=perfil_proveedor_id, intencion=intencion))
    vistas: set[tuple[str, str]] = set()
    for razon in datos.razones:
        par = (razon.intencion, razon.codigo)
        if par in vistas:
            continue
        vistas.add(par)
        session.add(
            PerfilProveedorRazon(
                perfil_proveedor_id=perfil_proveedor_id,
                intencion=razon.intencion,
                razon=razon.codigo,
            )
        )
    await session.flush()
    await sincronizar_categorias_derivadas(session, perfil_proveedor_id)


async def sincronizar_categorias_derivadas(session: AsyncSession, perfil_proveedor_id: UUID) -> list[str]:
    pares = [
        (item.intencion, item.razon)
        for item in (await session.exec(select(PerfilProveedorRazon))).all()
        if item.perfil_proveedor_id == perfil_proveedor_id
    ]
    nombres = categorias_derivadas_de_pares(pares)
    for item in list((await session.exec(select(PerfilProveedorCategoria))).all()):
        if item.perfil_proveedor_id == perfil_proveedor_id:
            await session.delete(item)
    for nombre in nombres:
        categoria = (
            await session.exec(select(CategoriaServicio).where(CategoriaServicio.nombre.ilike(nombre)))
        ).first()
        if categoria is None:
            categoria = CategoriaServicio(nombre=nombre)
            session.add(categoria)
            await session.flush()
        session.add(
            PerfilProveedorCategoria(perfil_proveedor_id=perfil_proveedor_id, categoria_id=categoria.id)
        )
    await session.flush()
    return nombres


async def categorias_del_proveedor(session: AsyncSession, perfil_proveedor_id: UUID) -> list[str]:
    ids = {
        item.categoria_id
        for item in (await session.exec(select(PerfilProveedorCategoria))).all()
        if item.perfil_proveedor_id == perfil_proveedor_id
    }
    nombres = [
        item.nombre
        for item in (await session.exec(select(CategoriaServicio))).all()
        if item.id in ids
    ]
    nombres.sort(key=lambda item: item.casefold())
    return nombres


async def editar_perfil_proveedor(
    session: AsyncSession,
    perfil_proveedor_id: UUID,
    datos: EditarPerfilProveedorIn,
) -> PerfilProveedorCoberturaOut:
    perfil = await session.get(PerfilProveedor, perfil_proveedor_id)
    if perfil is None:
        raise HTTPException(status_code=status.HTTP_404_NOT_FOUND, detail="Perfil proveedor no encontrado")
    if datos.nombre_comercial:
        perfil.nombre_comercial = datos.nombre_comercial
    if datos.descripcion:
        perfil.descripcion = datos.descripcion
    await guardar_cobertura_proveedor(session, perfil_proveedor_id, datos.cobertura)
    return await leer_cobertura_proveedor(session, perfil_proveedor_id)


async def asegurar_cobertura_desde_categorias(
    session: AsyncSession,
    perfil_proveedor_id: UUID,
    categorias: list[str],
    *,
    forzar: bool = False,
) -> None:
    tiene = any(
        item.perfil_proveedor_id == perfil_proveedor_id
        for item in (await session.exec(select(PerfilProveedorIntencion))).all()
    )
    if tiene and not forzar:
        await sincronizar_categorias_derivadas(session, perfil_proveedor_id)
        return
    intenciones, pares = pares_desde_categorias(categorias)
    if not intenciones:
        return
    cobertura = CoberturaProveedorIn(
        intenciones=list(intenciones),
        razones=[ProveedorRazonIn(intencion=i, codigo=c) for i, c in pares],
    )
    await guardar_cobertura_proveedor(session, perfil_proveedor_id, cobertura)