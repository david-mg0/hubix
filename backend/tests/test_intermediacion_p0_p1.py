import asyncio
from datetime import UTC, datetime, timedelta
from decimal import Decimal
import pytest
from fastapi import HTTPException

from app.models.entities import Calificacion, PerfilProveedorCategoria, PerfilProveedorIntencion, PerfilProveedorRazon
from app.models.enums import (
    EstadoEquipoComputo,
    IntencionSolicitud,
    LadoCalificacion,
    ModalidadServicio,
    SintomaSolicitud,
    TipoEquipoComputo,
    TipoHistorial,
)
from app.schemas.equipos import EquipoIn
from app.schemas.evidencias import FotoIn
from app.schemas.flujo import CalificacionIn, CotizacionCrearIn, InformeIn, TecnicoIn
from app.schemas.solicitudes import SolicitudCrearIn
from app.services.clasificacion import CATEGORIA_PARAGUAS, categoria_por_sintoma, guia_publicacion
from app.services.confianza import ficha_oferente
from app.services.cotizaciones import cotizar, elegir_cotizacion, listar_cotizaciones
from app.services.equipos import crear_equipo, detalle_equipo
from app.services.flujo_servicios import (
    asignar_tecnico,
    calificar,
    iniciar_servicio,
    obtener_servicio,
    registrar_informe,
    terminar_trabajo,
)
from app.services.solicitudes import decidir, mercado, publicar
from tests.sesion_memoria import SesionMemoria
from tests.test_flujo_h3_h14 import _categoria, _cliente, _datos, _empresa

_UBICACION = {
    "calle_numero": "Calle 1",
    "colonia": "Centro",
    "ciudad": "Tijuana",
    "estado": "Baja California",
    "codigo_postal": "22000",
}


def _vincular_categoria(sesion: SesionMemoria, perfil_id, categoria_id) -> None:
    sesion.add(PerfilProveedorCategoria(perfil_proveedor_id=perfil_id, categoria_id=categoria_id))


def _vincular_cobertura(sesion: SesionMemoria, perfil_id, pares: list[tuple[str, str]]) -> None:
    intenciones = {intencion for intencion, _ in pares}
    for intencion in intenciones:
        sesion.add(PerfilProveedorIntencion(perfil_proveedor_id=perfil_id, intencion=intencion))
    for intencion, codigo in pares:
        sesion.add(PerfilProveedorRazon(perfil_proveedor_id=perfil_id, intencion=intencion, razon=codigo))


def _cerrar_servicio(sesion, cliente, empresa, tecnico, solicitud):
    asyncio.run(decidir(sesion, empresa, solicitud.id, aceptar=True))
    cotizacion = asyncio.run(
        cotizar(
            sesion,
            empresa,
            solicitud.id,
            CotizacionCrearIn(
                descripcion="Visita",
                costo_mxn=Decimal("800"),
                condiciones="alcance",
                plazo_inicio_horas=48,
                modalidad=ModalidadServicio.en_sitio,
            ),
        )
    )
    servicio = asyncio.run(elegir_cotizacion(sesion, cliente, cotizacion.id))
    asyncio.run(asignar_tecnico(sesion, empresa, servicio.id, TecnicoIn(tecnico_usuario_id=tecnico.id)))
    asyncio.run(iniciar_servicio(sesion, tecnico, servicio.id))
    asyncio.run(terminar_trabajo(sesion, tecnico, servicio.id))
    asyncio.run(
        registrar_informe(
            sesion,
            tecnico,
            servicio.id,
            InformeIn(descripcion="Listo", tipo=TipoHistorial.mantenimiento),
        )
    )
    return servicio, cotizacion


def test_sintoma_no_seguro_publica_en_paraguas() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    paraguas = _categoria(sesion)
    paraguas.nombre = CATEGORIA_PARAGUAS
    sesion.add(paraguas)
    hardware = type(paraguas)(nombre="Hardware")
    sesion.add(hardware)
    datos = SolicitudCrearIn(
        titulo="No sé qué pasa",
        descripcion="El aparato raro",
        intencion=IntencionSolicitud.arreglar,
        sintoma=SintomaSolicitud.no_seguro,
        clasificacion_pendiente=True,
        ubicacion=_UBICACION,
    )
    salida = asyncio.run(publicar(sesion, cliente, datos))
    assert salida.categoria == CATEGORIA_PARAGUAS
    assert salida.clasificacion_pendiente is True
    assert salida.sintoma == "no_seguro"
    assert salida.intencion == "arreglar"


def test_sintoma_sin_internet_sugiere_redes() -> None:
    assert categoria_por_sintoma(SintomaSolicitud.sin_internet) == "Redes"
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    redes = _categoria(sesion)
    datos = SolicitudCrearIn(
        titulo="Sin wifi",
        descripcion="No hay internet",
        intencion=IntencionSolicitud.arreglar,
        sintoma=SintomaSolicitud.sin_internet,
        ubicacion=_UBICACION,
    )
    salida = asyncio.run(publicar(sesion, cliente, datos))
    assert salida.categoria == "Redes"
    assert salida.clasificacion_pendiente is False
    assert salida.intencion == "arreglar"
    assert salida.sintoma == "sin_internet"
    assert redes.nombre == "Redes"


def test_publicar_diagnosticar_persiste_intencion() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    _categoria(sesion)
    salida = asyncio.run(
        publicar(
            sesion,
            cliente,
            SolicitudCrearIn(
                titulo="Solo ver qué tiene",
                descripcion="Que me digan qué tiene la red",
                intencion=IntencionSolicitud.diagnosticar,
                sintoma=SintomaSolicitud.sin_internet,
                ubicacion=_UBICACION,
            ),
        )
    )
    assert salida.intencion == "diagnosticar"
    assert salida.sintoma == "sin_internet"
    assert salida.categoria == "Redes"
    assert salida.clasificacion_pendiente is False


def test_publicar_instalar_red_no_pendiente() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    _categoria(sesion)
    salida = asyncio.run(
        publicar(
            sesion,
            cliente,
            SolicitudCrearIn(
                titulo="Tendido de red",
                descripcion="Puntos de red en el lobby",
                intencion=IntencionSolicitud.instalar,
                sintoma="red",
                ubicacion=_UBICACION,
            ),
        )
    )
    assert salida.intencion == "instalar"
    assert salida.sintoma == "red"
    assert salida.categoria == "Redes"
    assert salida.clasificacion_pendiente is False


def test_publicar_asesoria_otro_paraguas() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    paraguas = _categoria(sesion)
    paraguas.nombre = CATEGORIA_PARAGUAS
    sesion.add(paraguas)
    salida = asyncio.run(
        publicar(
            sesion,
            cliente,
            SolicitudCrearIn(
                titulo="Asesoría suelta",
                descripcion="No encaja en las opciones",
                intencion=IntencionSolicitud.asesoria,
                sintoma="otro",
                ubicacion=_UBICACION,
            ),
        )
    )
    assert salida.intencion == "asesoria"
    assert salida.sintoma == "otro"
    assert salida.categoria == CATEGORIA_PARAGUAS
    assert salida.clasificacion_pendiente is True


def test_publicar_sin_intencion_se_rechaza() -> None:
    with pytest.raises(ValueError):
        SolicitudCrearIn(
            titulo="Sin intención",
            descripcion="Falta elegir",
            sintoma=SintomaSolicitud.sin_internet,
            ubicacion=_UBICACION,
        )


def test_publicar_arreglar_sin_sintoma_se_rechaza() -> None:
    with pytest.raises(ValueError):
        SolicitudCrearIn(
            titulo="Sin síntoma",
            descripcion="Falta el detalle",
            intencion=IntencionSolicitud.arreglar,
            ubicacion=_UBICACION,
        )


def test_publicar_instalar_sin_razon_se_rechaza() -> None:
    with pytest.raises(ValueError):
        SolicitudCrearIn(
            titulo="Instalar",
            descripcion="Falta la razón",
            intencion=IntencionSolicitud.instalar,
            ubicacion=_UBICACION,
        )


def test_guia_publicacion_trae_intenciones_y_razones() -> None:
    guia = guia_publicacion()
    valores = [item["valor"] for item in guia["intenciones"]]
    assert valores == ["arreglar", "diagnosticar", "instalar", "asesoria"]
    assert [item["valor"] for item in guia["sintomas"]] == [
        "no_enciende",
        "lento",
        "sin_internet",
        "error_pantalla",
        "virus",
        "no_seguro",
    ]
    assert {item["valor"] for item in guia["razones"]["instalar"]} == {"red", "camaras", "software", "pos", "otro"}
    assert {item["valor"] for item in guia["razones"]["asesoria"]} == {
        "compras",
        "seguridad",
        "respaldos",
        "red",
        "otro",
    }


def test_publicar_sin_cobertura_avisa() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    categoria = _categoria(sesion)
    salida = asyncio.run(publicar(sesion, cliente, _datos(categoria)))
    assert salida.sin_cobertura is True


def test_publicar_con_cobertura_no_avisa_limbo() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    empresa, _tecnico = _empresa(sesion)
    categoria = _categoria(sesion)
    _vincular_cobertura(sesion, empresa.perfil_proveedor_id, [("arreglar", "sin_internet")])
    salida = asyncio.run(publicar(sesion, cliente, _datos(categoria)))
    assert salida.sin_cobertura is False


def test_mercado_marca_cubre_por_par() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    empresa, _tecnico = _empresa(sesion)
    redes = _categoria(sesion)
    _vincular_cobertura(sesion, empresa.perfil_proveedor_id, [("arreglar", "sin_internet")])
    asyncio.run(publicar(sesion, cliente, _datos(redes)))
    todas, _ = asyncio.run(mercado(sesion, empresa))
    assert all(hasattr(item, "cubre") for item in todas)
    assert [item for item in todas if item.cubre]


def test_mercado_muestra_todas_y_marca_cobertura() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    empresa, _tecnico = _empresa(sesion)
    redes = _categoria(sesion)
    hardware = type(redes)(nombre="Hardware")
    sesion.add(hardware)
    _vincular_cobertura(sesion, empresa.perfil_proveedor_id, [("arreglar", "sin_internet")])
    asyncio.run(publicar(sesion, cliente, _datos(redes)))
    asyncio.run(
        publicar(
            sesion,
            cliente,
            SolicitudCrearIn(
                titulo="PC rota",
                descripcion="No enciende",
                categoria_id=hardware.id,
                intencion=IntencionSolicitud.arreglar,
                sintoma=SintomaSolicitud.no_enciende,
                ubicacion=_UBICACION,
            ),
        )
    )
    todas, _ = asyncio.run(mercado(sesion, empresa))
    assert {item.categoria for item in todas} == {"Redes", "Hardware"}
    cubre = [item for item in todas if item.cubre]
    assert [item.categoria for item in cubre] == ["Redes"]
    filtradas, _ = asyncio.run(mercado(sesion, empresa, sintomas=["no_enciende"]))
    assert len(filtradas) == 1
    assert filtradas[0].categoria == "Hardware"


def test_aviso_nueva_usa_pedido_no_categoria(monkeypatch: pytest.MonkeyPatch) -> None:
    capturados: list[dict] = []

    async def fake_aviso(**kwargs):
        capturados.append(kwargs)

    monkeypatch.setattr("app.services.avisos_negocio.aviso_solicitud_nueva", fake_aviso)
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    empresa, _tecnico = _empresa(sesion)
    categoria = _categoria(sesion)
    _vincular_cobertura(sesion, empresa.perfil_proveedor_id, [("arreglar", "sin_internet")])
    asyncio.run(publicar(sesion, cliente, _datos(categoria)))
    assert capturados
    assert "categoria" not in capturados[0]
    assert "pedido" in capturados[0]


def test_aviso_solicitud_nueva_se_dispara(monkeypatch: pytest.MonkeyPatch) -> None:
    llamados: list[str] = []

    async def fake_aviso(**kwargs):
        llamados.append(kwargs["correo_proveedor"])

    monkeypatch.setattr("app.services.avisos_negocio.aviso_solicitud_nueva", fake_aviso)
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    empresa, _tecnico = _empresa(sesion)
    categoria = _categoria(sesion)
    _vincular_cobertura(sesion, empresa.perfil_proveedor_id, [("arreglar", "sin_internet")])
    asyncio.run(publicar(sesion, cliente, _datos(categoria)))
    assert empresa.correo in llamados


def test_ficha_minima_equipo_y_expediente() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    empresa, tecnico = _empresa(sesion)
    categoria = _categoria(sesion)
    _vincular_categoria(sesion, empresa.perfil_proveedor_id, categoria.id)
    equipo = asyncio.run(
        crear_equipo(
            sesion,
            cliente,
            EquipoIn(nombre="Laptop almacén", tipo=TipoEquipoComputo.laptop, marca="Lenovo", modelo="E14"),
        )
    )
    assert equipo.tipo == TipoEquipoComputo.laptop
    assert equipo.marca == "Lenovo"
    solicitud = asyncio.run(
        publicar(
            sesion,
            cliente,
            SolicitudCrearIn(
                titulo="No enciende",
                descripcion="La laptop del almacén",
                categoria_id=categoria.id,
                intencion=IntencionSolicitud.arreglar,
                sintoma=SintomaSolicitud.no_enciende,
                equipo_ids=[equipo.id],
                fotos=[FotoIn(url="/uploads/falla.jpg", public_id="falla")],
                ubicacion=_UBICACION,
            ),
        )
    )
    assert solicitud.equipos[0].estado == EstadoEquipoComputo.en_mantenimiento
    assert solicitud.fotos[0].url == "/uploads/falla.jpg"
    _cerrar_servicio(sesion, cliente, empresa, tecnico, solicitud)
    ficha = asyncio.run(detalle_equipo(sesion, cliente, equipo.id))
    assert ficha.tipo == TipoEquipoComputo.laptop
    assert len(ficha.historial) == 1
    assert ficha.historial[0].tipo_informe == TipoHistorial.mantenimiento
    assert ficha.estado == EstadoEquipoComputo.activo


def test_ficha_confianza_solo_promedio_manual() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    empresa, tecnico = _empresa(sesion)
    categoria = _categoria(sesion)
    _vincular_categoria(sesion, empresa.perfil_proveedor_id, categoria.id)
    solicitud = asyncio.run(publicar(sesion, cliente, _datos(categoria)))
    servicio, _cot = _cerrar_servicio(sesion, cliente, empresa, tecnico, solicitud)
    asyncio.run(calificar(sesion, cliente, servicio.id, CalificacionIn(valor=Decimal("5"), comentario="Bien")))
    otra = asyncio.run(
        publicar(
            sesion,
            cliente,
            SolicitudCrearIn(
                titulo="Otra",
                descripcion="Otra",
                categoria_id=categoria.id,
                intencion=IntencionSolicitud.arreglar,
                sintoma=SintomaSolicitud.sin_internet,
                ubicacion=_UBICACION,
            ),
        )
    )
    asyncio.run(decidir(sesion, empresa, otra.id, aceptar=True))
    cotizacion = asyncio.run(
        cotizar(
            sesion,
            empresa,
            otra.id,
            CotizacionCrearIn(descripcion="B", costo_mxn=Decimal("100"), condiciones="ok"),
        )
    )
    lista = asyncio.run(listar_cotizaciones(sesion, cliente, otra.id))
    assert lista[0].id == cotizacion.id
    assert lista[0].promedio_manual == 5.0
    assert lista[0].n_calificaciones_manuales == 1
    assert lista[0].servicios_cerrados_con_cliente == 1
    assert lista[0].categorias == ["Redes"]
    assert "4.5" not in str(lista[0].promedio_manual)


def test_promedio_ignora_4_5_automatico() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    empresa, tecnico = _empresa(sesion)
    categoria = _categoria(sesion)
    solicitud = asyncio.run(publicar(sesion, cliente, _datos(categoria)))
    servicio, _cot = _cerrar_servicio(sesion, cliente, empresa, tecnico, solicitud)
    califs = [item for item in sesion.listas[Calificacion] if item.servicio_id == servicio.id]
    assert all(item.es_automatica for item in califs)
    from app.models.entities import Solicitud

    real = sesion.objetos[(Solicitud, solicitud.id)]
    ficha = asyncio.run(
        ficha_oferente(
            sesion,
            perfil_proveedor_id=empresa.perfil_proveedor_id,
            perfil_cliente_id=cliente.perfil_cliente_id,
            solicitud=real,
        )
    )
    assert ficha["promedio_manual"] is None
    assert ficha["n_calificaciones_manuales"] == 0


def test_calificar_antes_del_informe_queda_bloqueado() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    empresa, tecnico = _empresa(sesion)
    categoria = _categoria(sesion)
    solicitud = asyncio.run(publicar(sesion, cliente, _datos(categoria)))
    asyncio.run(decidir(sesion, empresa, solicitud.id, aceptar=True))
    cotizacion = asyncio.run(
        cotizar(
            sesion,
            empresa,
            solicitud.id,
            CotizacionCrearIn(descripcion="A", costo_mxn=Decimal("10"), condiciones="ok"),
        )
    )
    servicio = asyncio.run(elegir_cotizacion(sesion, cliente, cotizacion.id))
    with pytest.raises(HTTPException) as error:
        asyncio.run(calificar(sesion, cliente, servicio.id, CalificacionIn(valor=Decimal("3"))))
    assert error.value.status_code == 409
    asyncio.run(asignar_tecnico(sesion, empresa, servicio.id, TecnicoIn(tecnico_usuario_id=tecnico.id)))
    asyncio.run(iniciar_servicio(sesion, tecnico, servicio.id))
    asyncio.run(terminar_trabajo(sesion, tecnico, servicio.id))
    with pytest.raises(HTTPException) as error:
        asyncio.run(calificar(sesion, cliente, servicio.id, CalificacionIn(valor=Decimal("3"))))
    assert "informe" in error.value.detail.lower()


def test_calificar_despues_del_informe_reemplaza_automatica() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    empresa, tecnico = _empresa(sesion)
    categoria = _categoria(sesion)
    solicitud = asyncio.run(publicar(sesion, cliente, _datos(categoria)))
    servicio, _cot = _cerrar_servicio(sesion, cliente, empresa, tecnico, solicitud)
    salida = asyncio.run(calificar(sesion, cliente, servicio.id, CalificacionIn(valor=Decimal("2"), comentario="Tarde")))
    assert salida.es_automatica is False
    assert salida.valor == Decimal("2")
    manuales = [item for item in sesion.listas[Calificacion] if item.lado == LadoCalificacion.cliente]
    assert len(manuales) == 1
    assert manuales[0].es_automatica is False


def test_aviso_cotizacion_al_cliente(monkeypatch: pytest.MonkeyPatch) -> None:
    llamados: list[str] = []

    async def fake_aviso(**kwargs):
        llamados.append(kwargs["correo_cliente"])

    monkeypatch.setattr("app.services.avisos_negocio.aviso_cotizacion_enviada", fake_aviso)
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    empresa, _tecnico = _empresa(sesion)
    categoria = _categoria(sesion)
    solicitud = asyncio.run(publicar(sesion, cliente, _datos(categoria)))
    asyncio.run(decidir(sesion, empresa, solicitud.id, aceptar=True))
    asyncio.run(
        cotizar(
            sesion,
            empresa,
            solicitud.id,
            CotizacionCrearIn(descripcion="A", costo_mxn=Decimal("10"), condiciones="ok"),
        )
    )
    assert cliente.correo in llamados


def test_plazo_y_modalidad_quedan_en_el_servicio() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    empresa, tecnico = _empresa(sesion)
    categoria = _categoria(sesion)
    solicitud = asyncio.run(publicar(sesion, cliente, _datos(categoria)))
    asyncio.run(decidir(sesion, empresa, solicitud.id, aceptar=True))
    cotizacion = asyncio.run(
        cotizar(
            sesion,
            empresa,
            solicitud.id,
            CotizacionCrearIn(
                descripcion="Remoto",
                costo_mxn=Decimal("10"),
                condiciones="alcance",
                plazo_inicio_horas=72,
                modalidad=ModalidadServicio.remoto,
            ),
        )
    )
    assert cotizacion.plazo_inicio_horas == 72
    assert cotizacion.modalidad == ModalidadServicio.remoto
    servicio = asyncio.run(elegir_cotizacion(sesion, cliente, cotizacion.id))
    # SesionMemoria no pone creado_en; lo simulamos para el reloj.
    from app.models.entities import Servicio

    fila = sesion.objetos[(Servicio, servicio.id)]
    fila.creado_en = datetime.now(UTC) - timedelta(hours=80)
    detalle = asyncio.run(obtener_servicio(sesion, cliente, servicio.id))
    assert detalle.plazo_inicio_horas == 72
    assert detalle.modalidad == ModalidadServicio.remoto
    assert detalle.vencido_sin_iniciar is True
    from app.services.trabajos import listar_trabajos

    filas = asyncio.run(listar_trabajos(sesion))
    assert any(fila.vencido_sin_iniciar and fila.solicitud_id == solicitud.id for fila in filas)


def test_informe_guarda_fotos_y_equipos() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    empresa, tecnico = _empresa(sesion)
    categoria = _categoria(sesion)
    equipo = asyncio.run(
        crear_equipo(sesion, cliente, EquipoIn(nombre="Router", tipo=TipoEquipoComputo.red))
    )
    solicitud = asyncio.run(
        publicar(
            sesion,
            cliente,
            SolicitudCrearIn(
                titulo="Red",
                descripcion="Cae",
                categoria_id=categoria.id,
                intencion=IntencionSolicitud.arreglar,
                sintoma=SintomaSolicitud.sin_internet,
                equipo_ids=[equipo.id],
                ubicacion=_UBICACION,
            ),
        )
    )
    asyncio.run(decidir(sesion, empresa, solicitud.id, aceptar=True))
    cotizacion = asyncio.run(
        cotizar(
            sesion,
            empresa,
            solicitud.id,
            CotizacionCrearIn(descripcion="A", costo_mxn=Decimal("10"), condiciones="ok"),
        )
    )
    servicio = asyncio.run(elegir_cotizacion(sesion, cliente, cotizacion.id))
    asyncio.run(asignar_tecnico(sesion, empresa, servicio.id, TecnicoIn(tecnico_usuario_id=tecnico.id)))
    asyncio.run(iniciar_servicio(sesion, tecnico, servicio.id))
    asyncio.run(terminar_trabajo(sesion, tecnico, servicio.id))
    informe = asyncio.run(
        registrar_informe(
            sesion,
            tecnico,
            servicio.id,
            InformeIn(
                descripcion="Cable nuevo",
                tipo=TipoHistorial.cambio_de_pieza,
                detalle_pieza="UTP",
                fotos=[FotoIn(url="/uploads/despues.jpg")],
            ),
        )
    )
    assert informe.fotos[0].url == "/uploads/despues.jpg"
    assert informe.equipos[0].nombre == "Router"


def test_plazo_invalido_se_rechaza() -> None:
    with pytest.raises(ValueError):
        CotizacionCrearIn(
            descripcion="A",
            costo_mxn=Decimal("10"),
            condiciones="ok",
            plazo_inicio_horas=12,
        )


def test_subir_foto_local_sin_cloudinary(monkeypatch: pytest.MonkeyPatch, tmp_path) -> None:
    from app.adaptadores._resultado import EstadoEnvio, ResultadoExterno
    from app.services import evidencias as ev

    monkeypatch.setattr(ev, "UPLOADS_DIR", tmp_path)

    async def omitido(**kwargs):
        return ResultadoExterno(EstadoEnvio.omitido, "Cloudinary no configurado")

    monkeypatch.setattr(ev, "subir_archivo", omitido)
    foto = asyncio.run(ev.subir_foto_caso(contenido=b"jpeg-bytes", nombre_archivo="falla.jpg"))
    assert foto.url.startswith("/uploads/")
    assert (tmp_path / foto.public_id).read_bytes() == b"jpeg-bytes"
