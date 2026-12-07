"""cobertura proveedor por intención y razón

Revision ID: q4n369p4q4t3
Revises: p3m258o3p3s2
Create Date: 2026-12-03 15:10:00.000000

Mapeo categoría vieja → pares (intención, código) al rellenar filas nuevas:
Hardware→arreglar+no_enciende; Software→arreglar+lento, arreglar+error_pantalla;
Redes→arreglar+sin_internet, instalar+red; Ciberseguridad→arreglar+virus, asesoria+seguridad;
Soporte técnico→arreglar+no_seguro.
"""

from typing import Sequence, Union

import sqlalchemy as sa
from alembic import op


revision: str = "q4n369p4q4t3"
down_revision: Union[str, Sequence[str], None] = "p3m258o3p3s2"
branch_labels: Union[str, Sequence[str], None] = None
depends_on: Union[str, Sequence[str], None] = None


_MAPEO: dict[str, list[tuple[str, str]]] = {
    "Hardware": [("arreglar", "no_enciende")],
    "Software": [("arreglar", "lento"), ("arreglar", "error_pantalla")],
    "Redes": [("arreglar", "sin_internet"), ("instalar", "red")],
    "Ciberseguridad": [("arreglar", "virus"), ("asesoria", "seguridad")],
    "Soporte técnico": [("arreglar", "no_seguro")],
}


def upgrade() -> None:
    op.create_table(
        "perfil_proveedor_intencion",
        sa.Column("perfil_proveedor_id", sa.Uuid(), nullable=False),
        sa.Column("intencion", sa.String(), nullable=False),
        sa.ForeignKeyConstraint(["perfil_proveedor_id"], ["perfil_proveedor.id"]),
        sa.PrimaryKeyConstraint("perfil_proveedor_id", "intencion"),
    )
    op.create_table(
        "perfil_proveedor_razon",
        sa.Column("perfil_proveedor_id", sa.Uuid(), nullable=False),
        sa.Column("intencion", sa.String(), nullable=False),
        sa.Column("razon", sa.String(), nullable=False),
        sa.ForeignKeyConstraint(["perfil_proveedor_id"], ["perfil_proveedor.id"]),
        sa.PrimaryKeyConstraint("perfil_proveedor_id", "intencion", "razon"),
    )
    bind = op.get_bind()
    filas = bind.execute(
        sa.text(
            """
            SELECT ppc.perfil_proveedor_id, cs.nombre
            FROM perfil_proveedor_categoria ppc
            JOIN categoria_servicio cs ON cs.id = ppc.categoria_id
            """
        )
    ).fetchall()
    por_perfil: dict[str, set[str]] = {}
    pares: dict[str, set[tuple[str, str]]] = {}
    for perfil_id, nombre in filas:
        clave = str(perfil_id)
        por_perfil.setdefault(clave, set())
        pares.setdefault(clave, set())
        for intencion, razon in _MAPEO.get(nombre, []):
            por_perfil[clave].add(intencion)
            pares[clave].add((intencion, razon))
    for perfil_id, intenciones in por_perfil.items():
        for intencion in intenciones:
            bind.execute(
                sa.text(
                    """
                    INSERT INTO perfil_proveedor_intencion (perfil_proveedor_id, intencion)
                    VALUES (:perfil, :intencion)
                    ON CONFLICT DO NOTHING
                    """
                ),
                {"perfil": perfil_id, "intencion": intencion},
            )
    for perfil_id, items in pares.items():
        for intencion, razon in items:
            bind.execute(
                sa.text(
                    """
                    INSERT INTO perfil_proveedor_razon (perfil_proveedor_id, intencion, razon)
                    VALUES (:perfil, :intencion, :razon)
                    ON CONFLICT DO NOTHING
                    """
                ),
                {"perfil": perfil_id, "intencion": intencion, "razon": razon},
            )


def downgrade() -> None:
    op.drop_table("perfil_proveedor_razon")
    op.drop_table("perfil_proveedor_intencion")