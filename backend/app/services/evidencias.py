from pathlib import Path
from uuid import UUID, uuid4

from fastapi import HTTPException, status
from sqlmodel import select
from sqlmodel.ext.asyncio.session import AsyncSession

from app.adaptadores.archivos import subir_archivo
from app.adaptadores._resultado import EstadoEnvio
from app.models.entities import Evidencia, HistorialServicio, Solicitud
from app.schemas.evidencias import FotoIn, FotoOut

MAX_FOTOS = 3
MAX_BYTES = 5 * 1024 * 1024
TIPOS_OK = {".jpg", ".jpeg", ".png", ".webp", ".gif"}
UPLOADS_DIR = Path(__file__).resolve().parents[2] / "var" / "uploads"


def _out(fila: Evidencia) -> FotoOut:
    return FotoOut(id=fila.id, url=fila.url, public_id=fila.public_id, orden=fila.orden)


async def fotos_de_solicitud(session: AsyncSession, solicitud_id: UUID) -> list[FotoOut]:
    filas = [
        item
        for item in (await session.exec(select(Evidencia))).all()
        if item.solicitud_id == solicitud_id
    ]
    filas.sort(key=lambda item: item.orden)
    return [_out(item) for item in filas]


async def fotos_de_informe(session: AsyncSession, historial_id: UUID) -> list[FotoOut]:
    filas = [
        item
        for item in (await session.exec(select(Evidencia))).all()
        if item.historial_servicio_id == historial_id
    ]
    filas.sort(key=lambda item: item.orden)
    return [_out(item) for item in filas]


async def mapa_fotos_solicitud(session: AsyncSession) -> dict[UUID, list[FotoOut]]:
    resultado: dict[UUID, list[FotoOut]] = {}
    for item in (await session.exec(select(Evidencia))).all():
        if item.solicitud_id is None:
            continue
        resultado.setdefault(item.solicitud_id, []).append(_out(item))
    for lista in resultado.values():
        lista.sort(key=lambda foto: foto.orden)
    return resultado


async def guardar_fotos_solicitud(
    session: AsyncSession, solicitud: Solicitud, fotos: list[FotoIn]
) -> list[FotoOut]:
    return await _guardar(session, fotos, solicitud_id=solicitud.id)


async def guardar_fotos_informe(
    session: AsyncSession, informe: HistorialServicio, fotos: list[FotoIn]
) -> list[FotoOut]:
    return await _guardar(session, fotos, historial_servicio_id=informe.id)


async def _guardar(
    session: AsyncSession,
    fotos: list[FotoIn],
    *,
    solicitud_id: UUID | None = None,
    historial_servicio_id: UUID | None = None,
) -> list[FotoOut]:
    if len(fotos) > MAX_FOTOS:
        raise HTTPException(
            status_code=status.HTTP_422_UNPROCESSABLE_ENTITY,
            detail=f"Máximo {MAX_FOTOS} fotos",
        )
    salida: list[FotoOut] = []
    for orden, foto in enumerate(fotos):
        fila = Evidencia(
            solicitud_id=solicitud_id,
            historial_servicio_id=historial_servicio_id,
            url=foto.url,
            public_id=foto.public_id,
            orden=orden,
        )
        session.add(fila)
        salida.append(_out(fila))
    await session.flush()
    return salida


async def subir_foto_caso(*, contenido: bytes, nombre_archivo: str) -> FotoOut:
    if not contenido:
        raise HTTPException(status_code=status.HTTP_422_UNPROCESSABLE_ENTITY, detail="El archivo está vacío")
    if len(contenido) > MAX_BYTES:
        raise HTTPException(
            status_code=status.HTTP_422_UNPROCESSABLE_ENTITY,
            detail="La foto no puede pesar más de 5 MB",
        )
    sufijo = Path(nombre_archivo).suffix.lower() or ".jpg"
    if sufijo not in TIPOS_OK:
        raise HTTPException(
            status_code=status.HTTP_422_UNPROCESSABLE_ENTITY,
            detail="Usa JPG, PNG, WEBP o GIF",
        )
    resultado = await subir_archivo(
        contenido=contenido,
        nombre_archivo=nombre_archivo,
        carpeta="nexora/casos",
    )
    if resultado.estado == EstadoEnvio.enviado and resultado.referencia:
        return FotoOut(url=resultado.referencia, public_id=None, orden=0)
    UPLOADS_DIR.mkdir(parents=True, exist_ok=True)
    nombre = f"{uuid4().hex}{sufijo}"
    (UPLOADS_DIR / nombre).write_bytes(contenido)
    return FotoOut(url=f"/uploads/{nombre}", public_id=nombre, orden=0)
