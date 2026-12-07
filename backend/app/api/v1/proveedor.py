from uuid import UUID

from fastapi import APIRouter, Query

from app.api.deps import SessionDep, UsuarioActual
from app.schemas.flujo import CotizacionOut, HistorialItemOut, ServicioOut
from app.schemas.solicitudes import MercadoListaOut, MercadoSolicitudOut, ParticipacionOut
from app.schemas.proveedor import EditarPerfilProveedorIn, PerfilProveedorCoberturaOut
from app.schemas.tablero import TableroProveedorOut
from app.services.cobertura_proveedor import categorias_del_proveedor, editar_perfil_proveedor, leer_cobertura_proveedor
from app.services.perfiles import exigir_lado_administrativo
from app.services.tablero_proveedor import obtener_tablero_proveedor
from app.services.cotizaciones import elegir_cotizacion, rechazar_cotizacion
from app.services.historial import historial_cliente_acotado, historial_propio
from app.services.perfiles import exigir_proveedor
from app.services.solicitudes import mercado, por_cotizar, retirar

router = APIRouter(tags=["proveedor"])


@router.get("/proveedor/tablero", response_model=TableroProveedorOut)
async def consultar_tablero_proveedor(session: SessionDep, usuario: UsuarioActual) -> TableroProveedorOut:
    perfil_id = exigir_lado_administrativo(usuario)
    return await obtener_tablero_proveedor(session, usuario, perfil_id)


@router.get("/proveedor/categorias", response_model=list[str])
async def listar_categorias_propias(session: SessionDep, usuario: UsuarioActual) -> list[str]:
    return await categorias_del_proveedor(session, exigir_proveedor(usuario))


@router.get("/proveedor/perfil", response_model=PerfilProveedorCoberturaOut)
async def obtener_perfil_propio(session: SessionDep, usuario: UsuarioActual) -> PerfilProveedorCoberturaOut:
    perfil_id = exigir_proveedor(usuario)
    return await leer_cobertura_proveedor(session, perfil_id)


@router.patch("/proveedor/perfil", response_model=PerfilProveedorCoberturaOut)
async def editar_perfil_propio(
    datos: EditarPerfilProveedorIn,
    session: SessionDep,
    usuario: UsuarioActual,
) -> PerfilProveedorCoberturaOut:
    perfil_id = exigir_lado_administrativo(usuario)
    return await editar_perfil_proveedor(session, perfil_id, datos)


@router.get("/proveedor/solicitudes", response_model=MercadoListaOut)
async def listar_mercado(
    session: SessionDep,
    usuario: UsuarioActual,
    intenciones: list[str] | None = Query(None),
    sintomas: list[str] | None = Query(None),
) -> MercadoListaOut:
    solicitudes, avisos = await mercado(session, usuario, intenciones=intenciones, sintomas=sintomas)
    return MercadoListaOut(solicitudes=solicitudes, avisos=avisos)


@router.get("/proveedor/por-cotizar", response_model=list[MercadoSolicitudOut])
async def listar_por_cotizar(session: SessionDep, usuario: UsuarioActual) -> list[MercadoSolicitudOut]:
    return await por_cotizar(session, usuario)


@router.post("/participaciones/{participacion_id}/retirar", response_model=ParticipacionOut)
async def retirar_participacion(participacion_id: UUID, session: SessionDep, usuario: UsuarioActual) -> ParticipacionOut:
    # La ruta histórica está documentada bajo participaciones; se mantiene aquí
    # para no mezclarla con el mercado del proveedor.
    return await retirar(session, usuario, participacion_id)


@router.post("/cotizaciones/{cotizacion_id}/elegir", response_model=ServicioOut)
async def elegir(cotizacion_id: UUID, session: SessionDep, usuario: UsuarioActual) -> ServicioOut:
    return await elegir_cotizacion(session, usuario, cotizacion_id)


@router.post("/cotizaciones/{cotizacion_id}/rechazar", response_model=CotizacionOut)
async def rechazar(cotizacion_id: UUID, session: SessionDep, usuario: UsuarioActual) -> CotizacionOut:
    return await rechazar_cotizacion(session, usuario, cotizacion_id)


@router.get("/historial", response_model=list[HistorialItemOut])
async def historial(session: SessionDep, usuario: UsuarioActual) -> list[HistorialItemOut]:
    return await historial_propio(session, usuario)


@router.get("/clientes/{perfil_cliente_id}/historial", response_model=list[HistorialItemOut])
async def historial_de_cliente(
    perfil_cliente_id: UUID, session: SessionDep, usuario: UsuarioActual
) -> list[HistorialItemOut]:
    return await historial_cliente_acotado(session, usuario, perfil_cliente_id)
