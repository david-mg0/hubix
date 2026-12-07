import asyncio

import pytest
from fastapi import HTTPException

from app.services.cobertura_proveedor import (
    CoberturaProveedorIn,
    EditarPerfilProveedorIn,
    ProveedorRazonIn,
    editar_perfil_proveedor,
)
from app.services.perfiles import exigir_lado_administrativo
from tests.test_flujo_h3_h14 import _empresa


def test_tecnico_no_edita_perfil() -> None:
    from tests.sesion_memoria import SesionMemoria

    sesion = SesionMemoria()
    _admin, tecnico = _empresa(sesion)
    with pytest.raises(HTTPException) as error:
        exigir_lado_administrativo(tecnico)
    assert error.value.status_code == 403


def test_administrativo_edita_perfil_propio() -> None:
    from tests.sesion_memoria import SesionMemoria

    sesion = SesionMemoria()
    admin, _tecnico = _empresa(sesion)
    perfil_id = exigir_lado_administrativo(admin)
    salida = asyncio.run(
        editar_perfil_proveedor(
            sesion,
            perfil_id,
            EditarPerfilProveedorIn(
                nombre_comercial="Soporte Norte",
                descripcion="Redes y hardware",
                cobertura=CoberturaProveedorIn(
                    intenciones=["arreglar"],
                    razones=[ProveedorRazonIn(intencion="arreglar", codigo="sin_internet")],
                ),
            ),
        )
    )
    assert "sin_internet" in {r.codigo for r in salida.razones}


def test_admin_edita_otro_perfil() -> None:
    from tests.sesion_memoria import SesionMemoria

    sesion = SesionMemoria()
    admin, _tecnico = _empresa(sesion)
    perfil_id = admin.perfil_proveedor_id
    assert perfil_id is not None
    salida = asyncio.run(
        editar_perfil_proveedor(
            sesion,
            perfil_id,
            EditarPerfilProveedorIn(
                nombre_comercial="Soporte Norte",
                descripcion="Actualizado por admin API",
                cobertura=CoberturaProveedorIn(
                    intenciones=["instalar"],
                    razones=[ProveedorRazonIn(intencion="instalar", codigo="red")],
                ),
            ),
        )
    )
    assert salida.intenciones == ["instalar"]