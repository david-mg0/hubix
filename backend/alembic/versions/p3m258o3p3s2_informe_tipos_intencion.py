"""tipos de informe alineados a la intención de la solicitud

Revision ID: p3m258o3p3s2
Revises: o2l147n2o2r1
Create Date: 2026-12-03 14:25:00.000000
"""

from typing import Sequence, Union

from alembic import op


revision: str = "p3m258o3p3s2"
down_revision: Union[str, Sequence[str], None] = "o2l147n2o2r1"
branch_labels: Union[str, Sequence[str], None] = None
depends_on: Union[str, Sequence[str], None] = None

_NUEVOS = ("diagnostico", "mantenimiento", "cambio_de_pieza", "instalacion", "asesoria", "otro_servicio")
_ANTERIORES = ("mantenimiento", "cambio_de_pieza", "otro_servicio")


def upgrade() -> None:
    op.execute("ALTER TYPE tipohistorial RENAME TO tipohistorial_anterior")
    valores = ", ".join(f"'{item}'" for item in _NUEVOS)
    op.execute(f"CREATE TYPE tipohistorial AS ENUM ({valores})")
    op.execute(
        """
        ALTER TABLE historial_servicio
        ALTER COLUMN tipo TYPE tipohistorial
        USING tipo::text::tipohistorial
        """
    )
    op.execute("DROP TYPE tipohistorial_anterior")


def downgrade() -> None:
    op.execute(
        """
        UPDATE historial_servicio
        SET tipo = 'otro_servicio'
        WHERE tipo::text IN ('diagnostico', 'instalacion', 'asesoria')
        """
    )
    op.execute("ALTER TYPE tipohistorial RENAME TO tipohistorial_anterior")
    valores = ", ".join(f"'{item}'" for item in _ANTERIORES)
    op.execute(f"CREATE TYPE tipohistorial AS ENUM ({valores})")
    op.execute(
        """
        ALTER TABLE historial_servicio
        ALTER COLUMN tipo TYPE tipohistorial
        USING tipo::text::tipohistorial
        """
    )
    op.execute("DROP TYPE tipohistorial_anterior")
