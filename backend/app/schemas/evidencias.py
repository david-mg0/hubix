from uuid import UUID

from pydantic import BaseModel, Field, field_validator


class FotoIn(BaseModel):
    url: str = Field(min_length=1, max_length=2000)
    public_id: str | None = None

    @field_validator("url")
    @classmethod
    def _url(cls, valor: str) -> str:
        limpio = valor.strip()
        if not limpio:
            raise ValueError("La foto necesita una URL")
        return limpio

    @field_validator("public_id")
    @classmethod
    def _public(cls, valor: str | None) -> str | None:
        if valor is None:
            return None
        limpio = valor.strip()
        return limpio or None


class FotoOut(BaseModel):
    id: UUID | None = None
    url: str
    public_id: str | None = None
    orden: int = 0
