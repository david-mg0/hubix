"""Datos iniciales para desarrollo local. Idempotente: se puede reejecutar."""

from __future__ import annotations

import asyncio
from datetime import UTC, datetime
from decimal import Decimal
from typing import Literal

from sqlmodel import select
from sqlmodel.ext.asyncio.session import AsyncSession

from app.core.security import hash_password
from app.db.session import SessionLocal
from app.models.entities import (
    AlquilerEsp32,
    CategoriaServicio,
    Cotizacion,
    DispositivoEsp32,
    EquipoComputo,
    Participacion,
    Solicitud,
    SolicitudEquipo,
    TarifaAlquiler,
    Servicio,
    TarifaTramo,
    Ubicacion,
    Usuario,
)
from app.models.categorias import CATEGORIAS_SERVICIO
from app.models.enums import (
    EstadoEquipoComputo,
    EstadoParticipacion,
    EstadoServicio,
    EstadoSolicitud,
    FuncionProveedor,
    TipoCuenta,
    TipoPerfilCliente,
    TipoPerfilProveedor,
)
from app.schemas.auth import RegistroCliente, RegistroProveedor, UbicacionIn
from app.services.cobertura_proveedor import CoberturaProveedorIn, ProveedorRazonIn
from app.schemas.usuarios import MarcaIn
from app.seed_catalogo import (
    COBERTURA_PROVEEDOR,
    ADMIN_CORREO,
    ADMINS,
    BAJAS_SOLICITADAS,
    CASOS_EXTRA,
    CLIENTE_CORREO,
    CLIENTES,
    EQUIPOS_INACTIVOS,
    EQUIPOS_POR_CORREO,
    ESP32,
    FICHAS_EQUIPO,
    LUGARES,
    MARCAS_PERFIL,
    NEGOCIO_CORREO,
    PARTICIPACIONES_EXTRA,
    PROVEEDOR_CORREO,
    PROVEEDOR2_CORREO,
    PROVEEDORES,
    STAFF,
    TECNICO_CORREO,
    VINCULOS_DEMO,
)
from app.services.casos import armar_caso, asegurar_casos_demo
from app.services.ingresos import aplicar_cierre
from app.services.marcas import aplicar_marca, marcas_del_usuario
from app.services.registro import registrar_cliente, registrar_proveedor

DEMO_CONTRASENA = "demo12345"

TARIFA_N_ALQUILER = Decimal("10.00")
TRAMOS_COMISION = (
    (Decimal("0.00"), Decimal("1999.00"), Decimal("5.00")),
    (Decimal("2000.00"), Decimal("7999.00"), Decimal("7.00")),
    (Decimal("8000.00"), Decimal("24999.00"), Decimal("8.00")),
    (Decimal("25000.00"), None, Decimal("9.00")),
)

CATEGORIAS = CATEGORIAS_SERVICIO

_CLAVES_CASO = (
    "clave",
    "descripcion",
    "estado_solicitud",
    "con_cotizacion",
    "segunda_cotizacion",
    "estado_servicio",
    "con_informe",
    "calificacion",
    "reclamacion",
    "categoria_reclamacion",
    "marca_codigo",
    "marca_via_reclamacion",
    "marca_lado",
    "dirigida",
    "texto_cotizacion",
    "costo",
    "condiciones",
    "plazo_inicio_horas",
    "modalidad",
    "texto_cotizacion_b",
    "costo_b",
    "condiciones_b",
    "plazo_b",
    "modalidad_b",
    "texto_informe",
    "tipo_informe",
    "detalle_pieza",
    "motivo_reclamacion",
    "comentario_calificacion",
    "sintoma",
    "intencion",
    "clasificacion_pendiente",
)


class _Cuenta:
    def __init__(self, lugar: str, nombre: str, correo: str, contrasena: str) -> None:
        self.lugar = lugar
        self.nombre = nombre
        self.correo = correo
        self.contrasena = contrasena


def _como_dict(ubicacion: UbicacionIn) -> dict[str, str]:
    return {
        "calle_numero": ubicacion.calle_numero,
        "colonia": ubicacion.colonia,
        "ciudad": ubicacion.ciudad,
        "estado": ubicacion.estado,
        "codigo_postal": ubicacion.codigo_postal,
    }


async def _usuario_por_correo(session: AsyncSession, correo: str) -> Usuario | None:
    return (await session.exec(select(Usuario).where(Usuario.correo == correo))).first()


async def _como_empresa(usuario: Usuario) -> Usuario:
    """N7: el alta legado escribe `proveedor`; el esquema vigente es `empresa`."""
    if usuario.tipo_cuenta == TipoCuenta.proveedor:
        usuario.tipo_cuenta = TipoCuenta.empresa
    return usuario


async def _asegurar_admin(session: AsyncSession, *, nombre: str, correo: str, telefono: str) -> tuple[Usuario, _Cuenta]:
    cuenta = _Cuenta("administrador", nombre, correo, DEMO_CONTRASENA)
    existente = await _usuario_por_correo(session, correo)
    if existente is not None:
        print(f"  · admin ya existe ({correo})")
        return existente, cuenta
    admin = Usuario(
        nombre=nombre,
        correo=correo,
        contrasena_hash=hash_password(DEMO_CONTRASENA),
        telefono=telefono,
        tipo_cuenta=TipoCuenta.administrador,
    )
    session.add(admin)
    await session.flush()
    print(f"  · admin creado ({correo} / {DEMO_CONTRASENA})")
    return admin, cuenta


async def _asegurar_cliente(
    session: AsyncSession,
    admin: Usuario,
    *,
    nombre: str,
    correo: str,
    telefono: str,
    tipo: TipoPerfilCliente,
    ubicacion: UbicacionIn,
    nombre_comercial: str | None = None,
) -> tuple[Usuario, _Cuenta]:
    cuenta = _Cuenta("cliente", nombre, correo, DEMO_CONTRASENA)
    existente = await _usuario_por_correo(session, correo)
    if existente is not None:
        print(f"  · cliente ya existe ({correo})")
        return existente, cuenta
    usuario = await registrar_cliente(
        session,
        RegistroCliente(
            nombre=nombre,
            correo=correo,
            contrasena=DEMO_CONTRASENA,
            telefono=telefono,
            tipo=tipo,
            nombre_comercial=nombre_comercial,
            ubicacion=ubicacion,
        ),
        admin,
    )
    print(f"  · cliente creado ({correo} / {DEMO_CONTRASENA})")
    return usuario, cuenta


async def _asegurar_proveedor(
    session: AsyncSession,
    admin: Usuario,
    *,
    nombre: str,
    correo: str,
    telefono: str,
    tipo: TipoPerfilProveedor,
    nombre_comercial: str,
    descripcion: str,
    categorias: list[str],
    ubicacion: UbicacionIn,
    tipo_cuenta: Literal["empresa", "negocio"] = "empresa",
    cobertura: CoberturaProveedorIn | None = None,
) -> tuple[Usuario, _Cuenta]:
    lugar = "negocio" if tipo_cuenta == "negocio" else "empresa"
    cuenta = _Cuenta(lugar, nombre, correo, DEMO_CONTRASENA)
    existente = await _usuario_por_correo(session, correo)
    if existente is not None:
        if tipo_cuenta == "empresa":
            await _como_empresa(existente)
        assert existente.perfil_proveedor_id is not None
        if cobertura is None:
            raise ValueError(f"Falta COBERTURA_PROVEEDOR para {correo}")
        from app.services.cobertura_proveedor import guardar_cobertura_proveedor

        await guardar_cobertura_proveedor(session, existente.perfil_proveedor_id, cobertura)
        print(f"  · {lugar} ya existe ({correo})")
        return existente, cuenta
    if cobertura is None:
        raise ValueError(f"Falta COBERTURA_PROVEEDOR para {correo}")
    usuario = await registrar_proveedor(
        session,
        RegistroProveedor(
            nombre=nombre,
            correo=correo,
            contrasena=DEMO_CONTRASENA,
            telefono=telefono,
            tipo=tipo,
            nombre_comercial=nombre_comercial,
            descripcion=descripcion,
            cobertura=cobertura,
            tipo_cuenta=tipo_cuenta,
            ubicacion=ubicacion,
        ),
        admin,
    )
    print(f"  · {lugar} creado ({correo} / {DEMO_CONTRASENA})")
    return usuario, cuenta


async def _asegurar_usuario_empresa(
    session: AsyncSession,
    empresa: Usuario,
    *,
    nombre: str,
    correo: str,
    telefono: str,
    funcion: FuncionProveedor,
) -> tuple[Usuario, _Cuenta]:
    etiqueta = "técnico" if funcion == FuncionProveedor.tecnico else "administrativo"
    cuenta = _Cuenta(f"empresa · {etiqueta}", nombre, correo, DEMO_CONTRASENA)
    existente = await _usuario_por_correo(session, correo)
    if existente is not None:
        await _como_empresa(existente)
        print(f"  · {etiqueta} ya existe ({correo})")
        return existente, cuenta
    usuario = Usuario(
        nombre=nombre,
        correo=correo,
        contrasena_hash=hash_password(DEMO_CONTRASENA),
        telefono=telefono,
        tipo_cuenta=TipoCuenta.empresa,
        funcion=funcion,
        perfil_proveedor_id=empresa.perfil_proveedor_id,
    )
    session.add(usuario)
    await session.flush()
    print(f"  · {etiqueta} creado ({correo} / {DEMO_CONTRASENA})")
    return usuario, cuenta


async def _categoria_por_nombre(session: AsyncSession, nombre: str) -> CategoriaServicio:
    categoria = (
        await session.exec(select(CategoriaServicio).where(CategoriaServicio.nombre == nombre))
    ).first()
    if categoria is None:
        categoria = CategoriaServicio(nombre=nombre)
        session.add(categoria)
        await session.flush()
    return categoria


async def _asegurar_categorias(session: AsyncSession) -> dict[str, CategoriaServicio]:
    return {nombre: await _categoria_por_nombre(session, nombre) for nombre in CATEGORIAS}


async def _asegurar_coords(
    session: AsyncSession,
    *,
    perfil_cliente_id=None,
    perfil_proveedor_id=None,
    coords=None,
) -> None:
    if coords is None:
        return
    consulta = select(Ubicacion)
    if perfil_cliente_id is not None:
        consulta = consulta.where(Ubicacion.perfil_cliente_id == perfil_cliente_id)
    else:
        consulta = consulta.where(Ubicacion.perfil_proveedor_id == perfil_proveedor_id)
    ubicacion = (await session.exec(consulta)).first()
    if ubicacion is None:
        return
    if ubicacion.latitud is None or ubicacion.longitud is None:
        ubicacion.latitud, ubicacion.longitud = coords


async def _asegurar_equipos(session: AsyncSession, cliente: Usuario, nombres: list[str]) -> None:
    if cliente.perfil_cliente_id is None:
        return
    filas = {
        fila.nombre: fila
        for fila in (
            await session.exec(
                select(EquipoComputo).where(EquipoComputo.perfil_cliente_id == cliente.perfil_cliente_id)
            )
        ).all()
    }
    nuevos = 0
    for nombre in nombres:
        tipo, marca, modelo = FICHAS_EQUIPO.get(nombre, (None, None, None))
        if tipo is None:
            raise ValueError(f"Falta ficha de equipo: {nombre}")
        existente = filas.get(nombre)
        if existente is not None:
            existente.tipo = tipo
            existente.marca = marca
            existente.modelo = modelo
            continue
        session.add(
            EquipoComputo(
                perfil_cliente_id=cliente.perfil_cliente_id,
                nombre=nombre,
                tipo=tipo,
                marca=marca,
                modelo=modelo,
                estado=EstadoEquipoComputo.activo,
            )
        )
        nuevos += 1
    if nuevos:
        print(f"  · {nuevos} equipo(s) de {cliente.nombre}")


async def _equipo_por_nombre(
    session: AsyncSession, perfil_cliente_id, nombre: str
) -> EquipoComputo | None:
    return (
        await session.exec(
            select(EquipoComputo).where(
                EquipoComputo.perfil_cliente_id == perfil_cliente_id,
                EquipoComputo.nombre == nombre,
            )
        )
    ).first()


async def _solicitud_por_titulo(session: AsyncSession, titulo: str) -> Solicitud | None:
    return (await session.exec(select(Solicitud).where(Solicitud.titulo == titulo))).first()


async def _vincular_si_falta(session: AsyncSession, equipo: EquipoComputo, solicitud: Solicitud) -> None:
    existente = (
        await session.exec(
            select(SolicitudEquipo).where(
                SolicitudEquipo.solicitud_id == solicitud.id,
                SolicitudEquipo.equipo_id == equipo.id,
            )
        )
    ).first()
    if existente is None:
        session.add(SolicitudEquipo(solicitud_id=solicitud.id, equipo_id=equipo.id))
    if solicitud.estado in {EstadoSolicitud.abierta, EstadoSolicitud.asignada}:
        equipo.estado = EstadoEquipoComputo.en_mantenimiento


async def _asegurar_vinculos(
    session: AsyncSession,
    por_correo: dict[str, Usuario],
) -> None:
    pares: list[tuple[str, str, str]] = list(VINCULOS_DEMO)
    for caso in CASOS_EXTRA:
        for nombre in caso.get("equipos") or []:
            pares.append((caso["cliente"], nombre, caso["clave"]))
    hechos = 0
    for correo, nombre, titulo in pares:
        cliente = por_correo.get(correo)
        if cliente is None or cliente.perfil_cliente_id is None:
            continue
        equipo = await _equipo_por_nombre(session, cliente.perfil_cliente_id, nombre)
        solicitud = await _solicitud_por_titulo(session, titulo)
        if equipo is None or solicitud is None:
            continue
        await _vincular_si_falta(session, equipo, solicitud)
        hechos += 1
    for correo, nombre in EQUIPOS_INACTIVOS:
        cliente = por_correo.get(correo)
        if cliente is None or cliente.perfil_cliente_id is None:
            continue
        equipo = await _equipo_por_nombre(session, cliente.perfil_cliente_id, nombre)
        if equipo is not None and equipo.estado != EstadoEquipoComputo.en_mantenimiento:
            equipo.estado = EstadoEquipoComputo.inactivo
    print(f"  · vínculos solicitud-equipo ({hechos}) y estados")


async def _asegurar_tarifas(session: AsyncSession) -> Decimal:
    for desde, hasta, porcentaje in TRAMOS_COMISION:
        fila = (
            await session.exec(select(TarifaTramo).where(TarifaTramo.costo_desde_mxn == desde))
        ).first()
        if fila is None:
            session.add(
                TarifaTramo(costo_desde_mxn=desde, costo_hasta_mxn=hasta, porcentaje=porcentaje)
            )
    n_pct = (
        await session.exec(select(TarifaAlquiler).where(TarifaAlquiler.clave == "esp32_n"))
    ).first()
    if n_pct is None:
        n_pct = TarifaAlquiler(clave="esp32_n", porcentaje_n=TARIFA_N_ALQUILER)
        session.add(n_pct)
        await session.flush()
        print(f"  · tarifas RN-016 y N % alquiler ({TARIFA_N_ALQUILER})")
    else:
        print("  · tarifas ya existen")
    return n_pct.porcentaje_n


async def _dispositivo(session: AsyncSession, identificador: str, nombre: str) -> DispositivoEsp32:
    fila = (
        await session.exec(
            select(DispositivoEsp32).where(DispositivoEsp32.identificador == identificador)
        )
    ).first()
    if fila is None:
        fila = DispositivoEsp32(identificador=identificador, nombre=nombre)
        session.add(fila)
        await session.flush()
    elif fila.nombre != nombre:
        fila.nombre = nombre
    return fila


async def _asegurar_esp32(
    session: AsyncSession,
    por_correo: dict[str, Usuario],
    porcentaje_n: Decimal,
) -> None:
    libres = 0
    asignados = 0
    for item in ESP32:
        dispositivo = await _dispositivo(session, item["identificador"], item["nombre"])
        cliente = por_correo.get(item["cliente"]) if item.get("cliente") else None
        proveedor = por_correo.get(item["proveedor"]) if item.get("proveedor") else None
        if (
            cliente is not None
            and cliente.perfil_cliente_id is not None
            and dispositivo.perfil_cliente_id is None
            and dispositivo.perfil_proveedor_id is None
        ):
            dispositivo.perfil_cliente_id = cliente.perfil_cliente_id
        if (
            proveedor is not None
            and proveedor.perfil_proveedor_id is not None
            and dispositivo.perfil_proveedor_id is None
            and dispositivo.perfil_cliente_id is None
        ):
            dispositivo.perfil_proveedor_id = proveedor.perfil_proveedor_id

        perfiles: dict[str, object] = {}
        if dispositivo.perfil_proveedor_id is not None:
            perfiles["perfil_proveedor_id"] = dispositivo.perfil_proveedor_id
        elif dispositivo.perfil_cliente_id is not None:
            perfiles["perfil_cliente_id"] = dispositivo.perfil_cliente_id
        else:
            libres += 1
            continue

        activo = (
            await session.exec(
                select(AlquilerEsp32).where(
                    AlquilerEsp32.dispositivo_id == dispositivo.id,
                    AlquilerEsp32.desasignado_en.is_(None),
                )
            )
        ).first()
        if activo is None:
            activo = AlquilerEsp32(
                dispositivo_id=dispositivo.id,
                tokens_consumidos=int(item.get("tokens") or 0),
                porcentaje_n=porcentaje_n,
                **perfiles,
            )
            session.add(activo)
        else:
            activo.tokens_consumidos = int(item.get("tokens") or 0)
            activo.porcentaje_n = porcentaje_n
        asignados += 1
    print(f"  · pool ESP32 ({libres} libres, {asignados} alquilados)")


async def _asegurar_casos_extra(
    session: AsyncSession,
    por_correo: dict[str, Usuario],
    categorias: dict[str, CategoriaServicio],
) -> None:
    for spec in CASOS_EXTRA:
        cliente = por_correo[spec["cliente"]]
        proveedor = por_correo[spec["proveedor"]]
        proveedor_b = por_correo.get(spec["proveedor_b"]) if spec.get("proveedor_b") else None
        tecnico = por_correo.get(spec["tecnico"]) if spec.get("tecnico") else None
        lugar = LUGARES[spec["lugar"]]
        datos = {clave: spec[clave] for clave in _CLAVES_CASO if clave in spec}
        await armar_caso(
            session,
            cliente=cliente,
            proveedor=proveedor,
            proveedor_b=proveedor_b,
            tecnico=tecnico,
            categoria=categorias[spec["categoria"]],
            ubicacion=_como_dict(lugar["ubi"]),
            coords=lugar["coords"],
            **datos,
        )
    print(f"  · {len(CASOS_EXTRA)} casos extra (expedientes de Baja California)")


async def _asegurar_participaciones_extra(
    session: AsyncSession,
    por_correo: dict[str, Usuario],
) -> None:
    nuevas = 0
    for item in PARTICIPACIONES_EXTRA:
        solicitud = await _solicitud_por_titulo(session, item["titulo"])
        proveedor = por_correo.get(item["proveedor"])
        if solicitud is None or proveedor is None or proveedor.perfil_proveedor_id is None:
            continue
        existente = (
            await session.exec(
                select(Participacion).where(
                    Participacion.solicitud_id == solicitud.id,
                    Participacion.perfil_proveedor_id == proveedor.perfil_proveedor_id,
                )
            )
        ).first()
        if existente is not None:
            continue
        estado = EstadoParticipacion(item["estado"])
        session.add(
            Participacion(
                solicitud_id=solicitud.id,
                perfil_proveedor_id=proveedor.perfil_proveedor_id,
                estado=estado,
                aceptada_en=datetime.now(UTC) if estado != EstadoParticipacion.rechazada else None,
            )
        )
        nuevas += 1
    if nuevas:
        print(f"  · {nuevas} participaciones extra (pendiente / vencida / rechazada)")


async def _asegurar_marcas(session: AsyncSession, por_correo: dict[str, Usuario]) -> None:
    for bloque in MARCAS_PERFIL:
        usuario = por_correo.get(bloque["correo"])
        if usuario is None:
            continue
        if await marcas_del_usuario(session, usuario):
            continue
        for tipo, codigo, descripcion in bloque["items"]:
            await aplicar_marca(
                session,
                usuario,
                MarcaIn(tipo=tipo, codigo=codigo, descripcion=descripcion),
            )
        print(f"  · {len(bloque['items'])} marca(s) de {usuario.nombre}")


async def _asegurar_bajas(session: AsyncSession, por_correo: dict[str, Usuario]) -> None:
    ahora = datetime.now(UTC)
    for correo in BAJAS_SOLICITADAS:
        usuario = por_correo.get(correo)
        if usuario is None or usuario.baja_solicitada_en is not None:
            continue
        usuario.baja_solicitada_en = ahora
        print(f"  · baja de perfil solicitada ({correo})")


async def _asegurar_cierres(session: AsyncSession) -> None:
    """Los casos demo nacen cerrados sin pasar por el flujo; Ingresos lee la comisión de esos cierres."""
    cerrados = (
        await session.exec(select(Servicio).where(Servicio.estado == EstadoServicio.cerrado))
    ).all()
    for servicio in cerrados:
        cotizacion = await session.get(Cotizacion, servicio.cotizacion_id)
        if cotizacion is not None:
            await aplicar_cierre(session, servicio, cotizacion)
    await session.flush()


def _imprimir_cuentas(cuentas: list[_Cuenta]) -> None:
    orden = {
        "administrador": 0,
        "cliente": 1,
        "empresa": 2,
        "empresa · administrativo": 3,
        "empresa · técnico": 4,
        "negocio": 5,
    }
    print()
    print("Cuentas de prueba (se pueden repetir; no se duplican):")
    print(f"  {'lugar':<28} {'nombre':<22} {'correo':<34} contraseña")
    print("  " + "-" * 104)
    for cuenta in sorted(cuentas, key=lambda item: (orden.get(item.lugar, 9), item.nombre)):
        print(f"  {cuenta.lugar:<28} {cuenta.nombre:<22} {cuenta.correo:<34} {cuenta.contrasena}")
    print()
    print("El login en desarrollo abre con el administrador.")
    print("El resto entra con la misma contraseña de demo.")


async def sembrar() -> None:
    print("Sembrando datos locales…")
    cuentas: list[_Cuenta] = []
    por_correo: dict[str, Usuario] = {}
    async with SessionLocal() as session:
        admin = None
        for item in ADMINS:
            usuario, cuenta = await _asegurar_admin(session, **item)
            cuentas.append(cuenta)
            por_correo[item["correo"]] = usuario
            if admin is None:
                admin = usuario
        assert admin is not None

        for item in CLIENTES:
            lugar = LUGARES[item["lugar"]]
            usuario, cuenta = await _asegurar_cliente(
                session,
                admin,
                nombre=item["nombre"],
                correo=item["correo"],
                telefono=item["telefono"],
                tipo=item["tipo"],
                ubicacion=lugar["ubi"],
                nombre_comercial=item.get("nombre_comercial"),
            )
            cuentas.append(cuenta)
            por_correo[item["correo"]] = usuario
            await _asegurar_coords(
                session, perfil_cliente_id=usuario.perfil_cliente_id, coords=lugar["coords"]
            )
            await _asegurar_equipos(session, usuario, EQUIPOS_POR_CORREO.get(item["correo"], []))

        for item in PROVEEDORES:
            lugar = LUGARES[item["lugar"]]
            cobertura = None
            spec = COBERTURA_PROVEEDOR.get(item["correo"])
            if spec is not None:
                cobertura = CoberturaProveedorIn(
                    intenciones=list(spec["intenciones"]),
                    razones=[
                        ProveedorRazonIn(intencion=par[0], codigo=par[1]) for par in spec["razones"]
                    ],
                )
            usuario, cuenta = await _asegurar_proveedor(
                session,
                admin,
                nombre=item["nombre"],
                correo=item["correo"],
                telefono=item["telefono"],
                tipo=item["tipo"],
                nombre_comercial=item["nombre_comercial"],
                descripcion=item["descripcion"],
                categorias=item["categorias"],
                ubicacion=lugar["ubi"],
                tipo_cuenta=item["tipo_cuenta"],
                cobertura=cobertura,
            )
            cuentas.append(cuenta)
            por_correo[item["correo"]] = usuario
            await _asegurar_coords(
                session, perfil_proveedor_id=usuario.perfil_proveedor_id, coords=lugar["coords"]
            )

        for item in STAFF:
            empresa = por_correo[item["empresa"]]
            usuario, cuenta = await _asegurar_usuario_empresa(
                session,
                empresa,
                nombre=item["nombre"],
                correo=item["correo"],
                telefono=item["telefono"],
                funcion=item["funcion"],
            )
            cuentas.append(cuenta)
            por_correo[item["correo"]] = usuario

        categorias = await _asegurar_categorias(session)
        porcentaje_n = await _asegurar_tarifas(session)
        await _asegurar_esp32(session, por_correo, porcentaje_n)
        await asegurar_casos_demo(
            session,
            cliente=por_correo[CLIENTE_CORREO],
            proveedor=por_correo[PROVEEDOR_CORREO],
            proveedor_b=por_correo[PROVEEDOR2_CORREO],
            tecnico=por_correo[TECNICO_CORREO],
            categoria=categorias["Soporte técnico"],
            categorias=categorias,
        )
        print("  · casos de Trabajos asegurados")
        await _asegurar_casos_extra(session, por_correo, categorias)
        await _asegurar_participaciones_extra(session, por_correo)
        await _asegurar_vinculos(session, por_correo)
        await _asegurar_marcas(session, por_correo)
        await _asegurar_bajas(session, por_correo)
        await _asegurar_cierres(session)
        await session.commit()

    print("Listo.")
    _imprimir_cuentas(cuentas)


def main() -> None:
    asyncio.run(sembrar())


if __name__ == "__main__":
    main()
