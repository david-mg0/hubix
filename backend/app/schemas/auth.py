import re
from uuid import UUID

from pydantic import BaseModel, EmailStr, Field, field_validator, model_validator

from typing import Literal

from app.models.enums import FuncionProveedor, TipoCuenta, TipoPerfilCliente, TipoPerfilProveedor
from app.services.cobertura_proveedor import CoberturaProveedorIn

_DIGITOS = re.compile(r"\D+")


class UbicacionIn(BaseModel):
    calle_numero: str = Field(min_length=1)
    colonia: str = Field(min_length=1)
    ciudad: str = Field(min_length=1)
    estado: str = Field(min_length=1)
    codigo_postal: str

    @field_validator("calle_numero", "colonia", "ciudad", "estado")
    @classmethod
    def _texto(cls, value: str) -> str:
        limpio = value.strip()
        if not limpio:
            raise ValueError("Este dato es obligatorio")
        return limpio

    @field_validator("codigo_postal")
    @classmethod
    def _cp(cls, value: str) -> str:
        limpio = value.strip()
        if not re.fullmatch(r"\d{5}", limpio):
            raise ValueError("El código postal debe tener 5 dígitos")
        return limpio


class RegistroCliente(BaseModel):
    nombre: str = Field(min_length=1)
    correo: EmailStr
    contrasena: str = Field(min_length=8)
    telefono: str
    tipo: TipoPerfilCliente
    nombre_comercial: str | None = None
    ubicacion: UbicacionIn | None = Field(default=None)

    @field_validator("nombre", "nombre_comercial")
    @classmethod
    def _strip(cls, value: str | None) -> str | None:
        if value is None:
            return None
        limpio = value.strip()
        return limpio or None

    @field_validator("telefono")
    @classmethod
    def _telefono(cls, value: str) -> str:
        digitos = _DIGITOS.sub("", value)
        if len(digitos) != 10:
            raise ValueError("El teléfono debe tener 10 dígitos")
        return digitos

    @field_validator("correo")
    @classmethod
    def _correo(cls, value: EmailStr) -> str:
        return value.lower()

    @model_validator(mode="after")
    def _nombre_comercial_si_no_es_persona(self) -> "RegistroCliente":
        if self.tipo != TipoPerfilCliente.persona and not self.nombre_comercial:
            raise ValueError("La empresa necesita nombre comercial")
        return self


class RegistroProveedor(BaseModel):
    nombre: str = Field(min_length=1)
    correo: EmailStr
    contrasena: str = Field(min_length=8)
    telefono: str
    tipo: TipoPerfilProveedor
    nombre_comercial: str = Field(min_length=1)
    descripcion: str = Field(min_length=1)
    cobertura: CoberturaProveedorIn
    tipo_cuenta: Literal["empresa", "negocio"] = "empresa"
    ubicacion: UbicacionIn | None = Field(default=None)

    @field_validator("nombre", "nombre_comercial", "descripcion")
    @classmethod
    def _strip(cls, value: str) -> str:
        limpio = value.strip()
        if not limpio:
            raise ValueError("Este dato es obligatorio")
        return limpio

    @field_validator("telefono")
    @classmethod
    def _telefono(cls, value: str) -> str:
        digitos = _DIGITOS.sub("", value)
        if len(digitos) != 10:
            raise ValueError("El teléfono debe tener 10 dígitos")
        return digitos

    @field_validator("correo")
    @classmethod
    def _correo(cls, value: EmailStr) -> str:
        return value.lower()

class Login(BaseModel):
    correo: EmailStr
    contrasena: str

    @field_validator("correo")
    @classmethod
    def _correo(cls, value: EmailStr) -> str:
        return value.lower()


class RecuperarContrasenaIn(BaseModel):
    correo: EmailStr

    @field_validator("correo")
    @classmethod
    def _correo(cls, value: EmailStr) -> str:
        return value.lower()


class ConfirmarRecuperacionIn(BaseModel):
    token: str = Field(min_length=1)
    contrasena: str = Field(min_length=8)

    @field_validator("token")
    @classmethod
    def _token(cls, value: str) -> str:
        limpio = value.strip()
        if not limpio:
            raise ValueError("El token es obligatorio")
        return limpio


class TokenResponse(BaseModel):
    access_token: str
    token_type: str = "bearer"


class UsuarioOut(BaseModel):
    id: UUID
    nombre: str
    correo: str
    telefono: str
    tipo_cuenta: TipoCuenta
    funcion: FuncionProveedor | None
    perfil_cliente_id: UUID | None
    perfil_proveedor_id: UUID | None
