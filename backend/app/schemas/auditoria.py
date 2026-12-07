from datetime import datetime
from uuid import UUID

from pydantic import BaseModel


class AuditoriaEventoOut(BaseModel):
    id: UUID
    actor_usuario_id: UUID | None
    actor_nombre: str | None = None
    actor_correo: str | None = None
    actor_tipo: str | None = None
    actor_funcion: str | None = None
    accion: str
    entidad: str
    entidad_id: UUID | None
    entidad_nombre: str | None = None
    detalle: str | None
    creado_en: datetime | None


class AuditoriaListaOut(BaseModel):
    total: int
    eventos: list[AuditoriaEventoOut]
