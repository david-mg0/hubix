"""ciclo de intermediación: activo, fotos, plazo y clasificación

Revision ID: n1k036m1n1q0
Revises: m0j925l9m0p9
Create Date: 2026-12-03 11:20:00.000000
"""

from typing import Sequence, Union

import sqlalchemy as sa
from alembic import op


revision: str = "n1k036m1n1q0"
down_revision: Union[str, Sequence[str], None] = "m0j925l9m0p9"
branch_labels: Union[str, Sequence[str], None] = None
depends_on: Union[str, Sequence[str], None] = None


def upgrade() -> None:
    tipo = sa.Enum("laptop", "desktop", "impresora", "red", "otro", name="tipoequipocomputo")
    tipo.create(op.get_bind(), checkfirst=True)
    modalidad = sa.Enum("en_sitio", "remoto", name="modalidadservicio")
    modalidad.create(op.get_bind(), checkfirst=True)

    op.add_column(
        "solicitud",
        sa.Column("clasificacion_pendiente", sa.Boolean(), nullable=False, server_default=sa.false()),
    )
    op.add_column("solicitud", sa.Column("sintoma", sa.String(), nullable=True))
    op.alter_column("solicitud", "clasificacion_pendiente", server_default=None)

    op.add_column(
        "equipo_computo",
        sa.Column("tipo", tipo, nullable=False, server_default="otro"),
    )
    op.add_column("equipo_computo", sa.Column("marca", sa.String(), nullable=True))
    op.add_column("equipo_computo", sa.Column("modelo", sa.String(), nullable=True))
    op.alter_column("equipo_computo", "tipo", server_default=None)

    op.add_column(
        "cotizacion",
        sa.Column("plazo_inicio_horas", sa.Integer(), nullable=False, server_default="24"),
    )
    op.add_column(
        "cotizacion",
        sa.Column("modalidad", modalidad, nullable=False, server_default="en_sitio"),
    )
    op.alter_column("cotizacion", "plazo_inicio_horas", server_default=None)
    op.alter_column("cotizacion", "modalidad", server_default=None)

    op.create_table(
        "evidencia",
        sa.Column("id", sa.Uuid(), nullable=False),
        sa.Column("solicitud_id", sa.Uuid(), nullable=True),
        sa.Column("historial_servicio_id", sa.Uuid(), nullable=True),
        sa.Column("url", sa.String(), nullable=False),
        sa.Column("public_id", sa.String(), nullable=True),
        sa.Column("orden", sa.Integer(), nullable=False),
        sa.CheckConstraint(
            "(solicitud_id IS NOT NULL)::int + (historial_servicio_id IS NOT NULL)::int = 1",
            name="evidencia_un_dueno",
        ),
        sa.ForeignKeyConstraint(["solicitud_id"], ["solicitud.id"]),
        sa.ForeignKeyConstraint(["historial_servicio_id"], ["historial_servicio.id"]),
        sa.PrimaryKeyConstraint("id"),
    )
    op.create_index("ix_evidencia_solicitud_id", "evidencia", ["solicitud_id"], unique=False)
    op.create_index(
        "ix_evidencia_historial_servicio_id", "evidencia", ["historial_servicio_id"], unique=False
    )


def downgrade() -> None:
    op.drop_index("ix_evidencia_historial_servicio_id", table_name="evidencia")
    op.drop_index("ix_evidencia_solicitud_id", table_name="evidencia")
    op.drop_table("evidencia")
    op.drop_column("cotizacion", "modalidad")
    op.drop_column("cotizacion", "plazo_inicio_horas")
    op.drop_column("equipo_computo", "modelo")
    op.drop_column("equipo_computo", "marca")
    op.drop_column("equipo_computo", "tipo")
    op.drop_column("solicitud", "sintoma")
    op.drop_column("solicitud", "clasificacion_pendiente")
    sa.Enum(name="modalidadservicio").drop(op.get_bind(), checkfirst=True)
    sa.Enum(name="tipoequipocomputo").drop(op.get_bind(), checkfirst=True)
