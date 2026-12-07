from fastapi import APIRouter, Query
from pydantic import BaseModel

from app.adaptadores._resultado import EstadoEnvio
from app.adaptadores.osm import geocodificar_consulta, geocodificar_reversa
from app.api.deps import UsuarioActual

router = APIRouter(prefix="/mapa", tags=["mapa"])


class PuntoGeocodificadoOut(BaseModel):
    latitud: float | None
    longitud: float | None
    etiqueta: str
    estado: EstadoEnvio
    detalle: str


class DireccionReversaOut(BaseModel):
    calle: str
    colonia: str
    ciudad: str
    estado: str
    codigo_postal: str
    etiqueta: str
    geocodificacion: EstadoEnvio
    detalle: str


@router.get("/buscar", response_model=PuntoGeocodificadoOut)
async def buscar_mapa(
    usuario: UsuarioActual,
    q: str = Query(min_length=1, max_length=400),
) -> PuntoGeocodificadoOut:
    """Proxy autenticado de Nominatim search (admin y cliente). El UA no sale al SPA."""
    _ = usuario
    punto = await geocodificar_consulta(q)
    return PuntoGeocodificadoOut(
        latitud=punto.latitud,
        longitud=punto.longitud,
        etiqueta=punto.etiqueta,
        estado=punto.geocodificacion.estado,
        detalle=punto.geocodificacion.detalle,
    )


@router.get("/reversa", response_model=DireccionReversaOut)
async def reversa_mapa(
    usuario: UsuarioActual,
    lat: float = Query(ge=-90, le=90),
    lon: float = Query(ge=-180, le=180),
) -> DireccionReversaOut:
    """Proxy autenticado de Nominatim reverse (admin y cliente)."""
    _ = usuario
    direccion = await geocodificar_reversa(lat, lon)
    return DireccionReversaOut(
        calle=direccion.calle,
        colonia=direccion.colonia,
        ciudad=direccion.ciudad,
        estado=direccion.estado,
        codigo_postal=direccion.codigo_postal,
        etiqueta=direccion.etiqueta,
        geocodificacion=direccion.geocodificacion.estado,
        detalle=direccion.geocodificacion.detalle,
    )
