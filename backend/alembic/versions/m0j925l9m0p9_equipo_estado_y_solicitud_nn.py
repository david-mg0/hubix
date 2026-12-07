"""estados de equipo de cómputo y relación N:N con solicitud

Revision ID: m0j925l9m0p9
Revises: l9i814k8l9o8
Create Date: 2026-12-03 06:30:00.000000
"""

from typing import Sequence, Union

import sqlalchemy as sa
from alembic import op


revision: str = "m0j925l9m0p9"
down_revision: Union[str, Sequence[str], None] = "l9i814k8l9o8"
branch_labels: Union[str, Sequence[str], None] = None
depends_on: Union[str, Sequence[str], None] = None


def upgrade() -> None:
    estado = sa.Enum("activo", "en_mantenimiento", "inactivo", name="estadoequipocomputo")
    estado.create(op.get_bind(), checkfirst=True)
    op.add_column(
        "equipo_computo",
        sa.Column("estado", estado, nullable=False, server_default="activo"),
    )
    op.create_table(
        "solicitud_equipo",
        sa.Column("solicitud_id", sa.Uuid(), nullable=False),
        sa.Column("equipo_id", sa.Uuid(), nullable=False),
        sa.ForeignKeyConstraint(["solicitud_id"], ["solicitud.id"]),
        sa.ForeignKeyConstraint(["equipo_id"], ["equipo_computo.id"]),
        sa.PrimaryKeyConstraint("solicitud_id", "equipo_id"),
    )
    op.create_index("ix_solicitud_equipo_equipo_id", "solicitud_equipo", ["equipo_id"], unique=False)
    op.alter_column("equipo_computo", "estado", server_default=None)


def downgrade() -> None:
    op.drop_index("ix_solicitud_equipo_equipo_id", table_name="solicitud_equipo")
    op.drop_table("solicitud_equipo")
    op.drop_column("equipo_computo", "estado")
    sa.Enum(name="estadoequipocomputo").drop(op.get_bind(), checkfirst=True)
