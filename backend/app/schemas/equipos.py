from datetime import datetime
from uuid import UUID

from pydantic import BaseModel, Field, field_validator

from app.models.enums import EstadoEquipoComputo, TipoEquipoComputo, TipoHistorial


class EquipoIn(BaseModel):
    nombre: str = Field(min_length=1, max_length=120)
    tipo: TipoEquipoComputo = TipoEquipoComputo.otro
    marca: str | None = Field(default=None, max_length=80)
    modelo: str | None = Field(default=None, max_length=80)

    @field_validator("nombre")
    @classmethod
    def _nombre(cls, valor: str) -> str:
        limpio = valor.strip()
        if not limpio:
            raise ValueError("El nombre del equipo es obligatorio")
        return limpio

    @field_validator("marca", "modelo")
    @classmethod
    def _opcional(cls, valor: str | None) -> str | None:
        if valor is None:
            return None
        limpio = valor.strip()
        return limpio or None


class EquipoOut(BaseModel):
    id: UUID
    perfil_cliente_id: UUID
    nombre: str
    tipo: TipoEquipoComputo = TipoEquipoComputo.otro
    marca: str | None = None
    modelo: str | None = None
    estado: EstadoEquipoComputo


class EquipoHistorialItem(BaseModel):
    servicio_id: UUID
    solicitud_id: UUID
    titulo: str
    tipo_informe: TipoHistorial | None = None
    fecha: datetime | None = None
    estado: str


class EquipoDetalleOut(EquipoOut):
    historial: list[EquipoHistorialItem] = Field(default_factory=list)
