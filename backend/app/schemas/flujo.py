from datetime import datetime
from decimal import Decimal
from typing import Literal
from uuid import UUID

from pydantic import BaseModel, Field, model_validator

from app.models.enums import (
    EstadoCotizacion,
    EstadoParticipacion,
    EstadoServicio,
    FuncionProveedor,
    LadoCalificacion,
    ModalidadServicio,
    PLAZOS_INICIO_HORAS,
    TipoCuenta,
    TipoHistorial,
)
from app.schemas.equipos import EquipoOut
from app.schemas.evidencias import FotoIn, FotoOut
from app.schemas.solicitudes import UbicacionSolicitudOut


class CotizacionCrearIn(BaseModel):
    descripcion: str = Field(min_length=1)
    costo_mxn: Decimal = Field(gt=0)
    condiciones: str = Field(min_length=1)
    plazo_inicio_horas: int = 24
    modalidad: ModalidadServicio = ModalidadServicio.en_sitio

    @model_validator(mode="after")
    def _texto(self) -> "CotizacionCrearIn":
        self.descripcion = self.descripcion.strip()
        self.condiciones = self.condiciones.strip()
        if not self.descripcion or not self.condiciones:
            raise ValueError("La descripción y las condiciones son obligatorias")
        if self.plazo_inicio_horas not in PLAZOS_INICIO_HORAS:
            raise ValueError("El plazo de inicio debe ser 24, 48 o 72 horas")
        return self


class CotizacionOut(BaseModel):
    id: UUID
    solicitud_id: UUID
    perfil_proveedor_id: UUID
    participacion_id: UUID
    descripcion: str
    costo_mxn: Decimal | None = None
    condiciones: str
    plazo_inicio_horas: int = 24
    modalidad: ModalidadServicio = ModalidadServicio.en_sitio
    estado: EstadoCotizacion
    creado_en: datetime | None
    proveedor: str = "Proveedor"
    categorias: list[str] = Field(default_factory=list)
    intenciones: list[str] = Field(default_factory=list)
    cobertura_etiquetas: list[str] = Field(default_factory=list)
    promedio_manual: float | None = None
    n_calificaciones_manuales: int = 0
    servicios_cerrados_con_cliente: int = 0
    dirigida: bool = False


class InformeIn(BaseModel):
    descripcion: str = Field(min_length=1)
    tipo: TipoHistorial
    detalle_pieza: str | None = None
    fecha: datetime | None = None
    fotos: list[FotoIn] = Field(default_factory=list, max_length=3)

    @model_validator(mode="after")
    def _pieza(self) -> "InformeIn":
        self.descripcion = self.descripcion.strip()
        if self.detalle_pieza:
            self.detalle_pieza = self.detalle_pieza.strip() or None
        if self.tipo == TipoHistorial.cambio_de_pieza and not self.detalle_pieza:
            raise ValueError("El cambio de pieza requiere el detalle de la pieza")
        if self.tipo != TipoHistorial.cambio_de_pieza:
            self.detalle_pieza = None
        return self


class CalificacionIn(BaseModel):
    valor: Decimal = Field(ge=Decimal("1"), le=Decimal("5"))
    comentario: str | None = None

    @model_validator(mode="after")
    def _comentario(self) -> "CalificacionIn":
        if self.comentario:
            self.comentario = self.comentario.strip() or None
        return self


class TecnicoIn(BaseModel):
    tecnico_usuario_id: UUID


class ServicioOut(BaseModel):
    id: UUID
    solicitud_id: UUID
    cotizacion_id: UUID
    perfil_proveedor_id: UUID
    tecnico_usuario_id: UUID | None
    estado: str
    creado_en: datetime | None


class ReclamacionResumenOut(BaseModel):
    id: UUID
    categoria: str
    categoria_etiqueta: str
    motivo: str
    estado: str
    lado: str


class InformeOut(BaseModel):
    id: UUID
    servicio_id: UUID
    tecnico_usuario_id: UUID
    descripcion: str
    tipo: TipoHistorial
    detalle_pieza: str | None
    fecha: datetime
    fotos: list[FotoOut] = Field(default_factory=list)
    equipos: list[EquipoOut] = Field(default_factory=list)


class CalificacionOut(BaseModel):
    id: UUID
    servicio_id: UUID
    lado: LadoCalificacion
    valor: Decimal
    comentario: str | None
    es_automatica: bool


class ServicioDetalleOut(ServicioOut):
    titulo: str
    categoria: str
    descripcion: str
    estado_solicitud: str | None = None
    datos_cerrados: bool = False
    costo_mxn: Decimal | None = None
    cliente: str
    proveedor: str
    tecnico: str | None = None
    informe: InformeOut | None = None
    calificaciones: list[CalificacionOut] = Field(default_factory=list)
    reclamacion_abierta: ReclamacionResumenOut | None = None
    reclamaciones_abiertas: list[ReclamacionResumenOut] = Field(default_factory=list)
    plazo_inicio_horas: int | None = None
    modalidad: ModalidadServicio | None = None
    inicia_antes_de: datetime | None = None
    vencido_sin_iniciar: bool = False
    equipos: list[EquipoOut] = Field(default_factory=list)
    fotos_solicitud: list[FotoOut] = Field(default_factory=list)
    ubicacion: UbicacionSolicitudOut | None = None
    intencion: str | None = None
    sintoma: str | None = None


class HistorialItemOut(BaseModel):
    servicio_id: UUID
    solicitud_id: UUID
    titulo: str
    estado: str
    perfil_proveedor_id: UUID
    costo_mxn: Decimal | None
    creado_en: datetime | None
    informe: InformeOut | None = None
    cliente: str | None = None
    proveedor: str | None = None
    tecnico: str | None = None
    categoria: str | None = None
    equipos: list[EquipoOut] = Field(default_factory=list)


class ExtraUsuarioIn(BaseModel):
    nombre: str = Field(min_length=1)
    correo: str
    contrasena: str = Field(min_length=8)
    telefono: str
    funcion: Literal["administrativo", "tecnico"]


class BajaUsuarioIn(BaseModel):
    tecnico_reemplazo_id: UUID | None = None


class ConversionPedirIn(BaseModel):
    hacia: Literal["empresa", "negocio"]


class ConversionPedirEstadoOut(BaseModel):
    puede_pedir: bool
    motivo: str | None = None
    solicitudes_activas: int = 0
    conversion_pendiente: bool = False


class ConversionAutorizarIn(BaseModel):
    extras_a_eliminar: list[UUID] = Field(default_factory=list)


class ConversionOut(BaseModel):
    perfil_proveedor_id: UUID
    desde: TipoCuenta
    hacia: TipoCuenta
    estado: Literal["solicitada", "autorizada", "rechazada"]
    extras: list[UUID]
    detalle: str | None
    pedido_en: datetime | None
    actor_usuario_id: UUID | None


class EmpresaUsuarioOut(BaseModel):
    id: UUID
    nombre: str
    correo: str
    telefono: str
    tipo_cuenta: TipoCuenta
    funcion: FuncionProveedor | None
    primera: bool
    baja_procesada: bool


class ParticipacionDetalleOut(BaseModel):
    id: UUID
    solicitud_id: UUID
    perfil_proveedor_id: UUID
    estado: EstadoParticipacion
    aceptada_en: datetime | None
