"""intención de la solicitud (arreglar, diagnosticar, instalar, asesoría)

Revision ID: o2l147n2o2r1
Revises: n1k036m1n1q0
Create Date: 2026-12-03 14:20:00.000000
"""

from typing import Sequence, Union

import sqlalchemy as sa
from alembic import op


revision: str = "o2l147n2o2r1"
down_revision: Union[str, Sequence[str], None] = "n1k036m1n1q0"
branch_labels: Union[str, Sequence[str], None] = None
depends_on: Union[str, Sequence[str], None] = None


def upgrade() -> None:
    op.add_column(
        "solicitud",
        sa.Column("intencion", sa.String(), nullable=False, server_default="arreglar"),
    )
    op.alter_column("solicitud", "intencion", server_default=None)


def downgrade() -> None:
    op.drop_column("solicitud", "intencion")
