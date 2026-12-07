from app.models.categorias import CATEGORIAS_SERVICIO
from app.models.enums import (
    ETIQUETAS_INTENCION,
    ETIQUETAS_RAZON_ASESORIA,
    ETIQUETAS_RAZON_INSTALAR,
    ETIQUETAS_SINTOMA,
    IntencionSolicitud,
    RazonAsesoria,
    RazonInstalar,
    SintomaSolicitud,
    TEXTOS_INTENCION,
)

CATEGORIA_PARAGUAS = "Soporte técnico"

SINTOMA_A_CATEGORIA: dict[SintomaSolicitud, str] = {
    SintomaSolicitud.no_enciende: "Hardware",
    SintomaSolicitud.lento: "Software",
    SintomaSolicitud.sin_internet: "Redes",
    SintomaSolicitud.error_pantalla: "Software",
    SintomaSolicitud.virus: "Ciberseguridad",
    SintomaSolicitud.no_seguro: CATEGORIA_PARAGUAS,
}

EJEMPLOS_SINTOMA: dict[SintomaSolicitud, str] = {
    SintomaSolicitud.no_enciende: "No da imagen, no responde el botón o se apaga solo.",
    SintomaSolicitud.lento: "Tarda en abrir programas o se congela.",
    SintomaSolicitud.sin_internet: "No carga páginas, el Wi-Fi no aparece o el cable no da red.",
    SintomaSolicitud.error_pantalla: "Un recuadro de error, pantalla azul o la app no abre.",
    SintomaSolicitud.virus: "Aviso de amenaza, anuncios raros o archivos cifrados.",
    SintomaSolicitud.no_seguro: "Publicamos en soporte técnico y el proveedor ve que falta clasificar.",
}

RAZON_INSTALAR_A_CATEGORIA: dict[RazonInstalar, str] = {
    RazonInstalar.red: "Redes",
    RazonInstalar.camaras: "Redes",
    RazonInstalar.software: "Software",
    RazonInstalar.pos: "Software",
    RazonInstalar.otro: CATEGORIA_PARAGUAS,
}

EJEMPLOS_RAZON_INSTALAR: dict[RazonInstalar, str] = {
    RazonInstalar.red: "Cableado, Wi-Fi, puntos de red.",
    RazonInstalar.camaras: "Cámaras y grabación.",
    RazonInstalar.software: "Windows, Office, sistema de oficina.",
    RazonInstalar.pos: "Punto de venta o caja.",
    RazonInstalar.otro: "Otra instalación; el proveedor ve clasificación pendiente.",
}

RAZON_ASESORIA_A_CATEGORIA: dict[RazonAsesoria, str] = {
    RazonAsesoria.compras: CATEGORIA_PARAGUAS,
    RazonAsesoria.seguridad: "Ciberseguridad",
    RazonAsesoria.respaldos: CATEGORIA_PARAGUAS,
    RazonAsesoria.red: "Redes",
    RazonAsesoria.otro: CATEGORIA_PARAGUAS,
}

EJEMPLOS_RAZON_ASESORIA: dict[RazonAsesoria, str] = {
    RazonAsesoria.compras: "Qué equipo o licencia conviene.",
    RazonAsesoria.seguridad: "Contraseñas, amenazas, endurecer.",
    RazonAsesoria.respaldos: "Copias y recuperación.",
    RazonAsesoria.red: "Cómo dejar internet o Wi-Fi.",
    RazonAsesoria.otro: "Otra asesoría; el proveedor ve clasificación pendiente.",
}

INTENCIONES_CON_SINTOMA = frozenset({IntencionSolicitud.arreglar, IntencionSolicitud.diagnosticar})
INTENCIONES_CON_RAZON_INSTALAR = frozenset({IntencionSolicitud.instalar})
INTENCIONES_CON_RAZON_ASESORIA = frozenset({IntencionSolicitud.asesoria})


def _como_intencion(valor: IntencionSolicitud | str | None) -> IntencionSolicitud | None:
    if valor is None or valor == "":
        return None
    return valor if isinstance(valor, IntencionSolicitud) else IntencionSolicitud(valor)


def _como_sintoma(valor: SintomaSolicitud | str | None) -> SintomaSolicitud | None:
    if valor is None or valor == "":
        return None
    return valor if isinstance(valor, SintomaSolicitud) else SintomaSolicitud(valor)


def categoria_por_sintoma(sintoma: SintomaSolicitud | str | None) -> str | None:
    clave = _como_sintoma(sintoma)
    if clave is None:
        return None
    return SINTOMA_A_CATEGORIA[clave]


def razones_de(intencion: IntencionSolicitud | str | None) -> frozenset[str]:
    clave = _como_intencion(intencion)
    if clave in INTENCIONES_CON_SINTOMA:
        return frozenset(item.value for item in SintomaSolicitud)
    if clave in INTENCIONES_CON_RAZON_INSTALAR:
        return frozenset(item.value for item in RazonInstalar)
    if clave in INTENCIONES_CON_RAZON_ASESORIA:
        return frozenset(item.value for item in RazonAsesoria)
    return frozenset()


def mensaje_razon_obligatoria(intencion: IntencionSolicitud | str | None) -> str:
    clave = _como_intencion(intencion)
    if clave == IntencionSolicitud.instalar:
        return "Elige qué hay que instalar o configurar"
    if clave == IntencionSolicitud.asesoria:
        return "Elige de qué quieres asesoría"
    return "Elige qué te está pasando. Si no sabes, marca «No estoy seguro»."


def categoria_sugerida(
    intencion: IntencionSolicitud | str | None,
    razon: SintomaSolicitud | str | None,
) -> str | None:
    if razon is None or razon == "":
        return None
    clave = _como_intencion(intencion) or IntencionSolicitud.arreglar
    if clave in INTENCIONES_CON_SINTOMA:
        return categoria_por_sintoma(razon)
    if clave == IntencionSolicitud.instalar:
        item = razon if isinstance(razon, RazonInstalar) else RazonInstalar(razon)
        return RAZON_INSTALAR_A_CATEGORIA[item]
    if clave == IntencionSolicitud.asesoria:
        item = razon if isinstance(razon, RazonAsesoria) else RazonAsesoria(razon)
        return RAZON_ASESORIA_A_CATEGORIA[item]
    return None


def es_clasificacion_pendiente(
    sintoma: SintomaSolicitud | str | None,
    marcado: bool,
    intencion: IntencionSolicitud | str | None = None,
) -> bool:
    if marcado:
        return True
    clave = _como_intencion(intencion) or IntencionSolicitud.arreglar
    codigo = sintoma.value if isinstance(sintoma, SintomaSolicitud) else sintoma
    if clave in INTENCIONES_CON_SINTOMA:
        return codigo in {SintomaSolicitud.no_seguro, SintomaSolicitud.no_seguro.value}
    if clave in {IntencionSolicitud.instalar, IntencionSolicitud.asesoria}:
        return codigo in {RazonInstalar.otro.value, RazonAsesoria.otro.value}
    return False


def etiqueta_intencion(intencion: IntencionSolicitud | str | None) -> str | None:
    clave = _como_intencion(intencion)
    if clave is None:
        return None
    return ETIQUETAS_INTENCION[clave]


def etiqueta_razon(
    intencion: IntencionSolicitud | str | None,
    razon: SintomaSolicitud | str | None,
) -> str | None:
    if razon is None or razon == "":
        return None
    clave = _como_intencion(intencion) or IntencionSolicitud.arreglar
    codigo = razon.value if hasattr(razon, "value") else str(razon)
    if clave in INTENCIONES_CON_SINTOMA:
        item = _como_sintoma(razon)
        return ETIQUETAS_SINTOMA[item] if item is not None else codigo
    if clave == IntencionSolicitud.instalar:
        item = razon if isinstance(razon, RazonInstalar) else RazonInstalar(codigo)
        return ETIQUETAS_RAZON_INSTALAR[item]
    if clave == IntencionSolicitud.asesoria:
        item = razon if isinstance(razon, RazonAsesoria) else RazonAsesoria(codigo)
        return ETIQUETAS_RAZON_ASESORIA[item]
    return codigo


def guia_sintomas() -> list[dict[str, str]]:
    return [
        {
            "valor": item.value,
            "etiqueta": ETIQUETAS_SINTOMA[item],
            "categoria": SINTOMA_A_CATEGORIA[item],
            "ejemplo": EJEMPLOS_SINTOMA[item],
        }
        for item in SintomaSolicitud
    ]


def _guia_instalar() -> list[dict[str, str]]:
    return [
        {
            "valor": item.value,
            "etiqueta": ETIQUETAS_RAZON_INSTALAR[item],
            "categoria": RAZON_INSTALAR_A_CATEGORIA[item],
            "ejemplo": EJEMPLOS_RAZON_INSTALAR[item],
        }
        for item in RazonInstalar
    ]


def _guia_asesoria() -> list[dict[str, str]]:
    return [
        {
            "valor": item.value,
            "etiqueta": ETIQUETAS_RAZON_ASESORIA[item],
            "categoria": RAZON_ASESORIA_A_CATEGORIA[item],
            "ejemplo": EJEMPLOS_RAZON_ASESORIA[item],
        }
        for item in RazonAsesoria
    ]


def guia_publicacion() -> dict[str, object]:
    sintomas = guia_sintomas()
    return {
        "intenciones": [
            {
                "valor": item.value,
                "etiqueta": ETIQUETAS_INTENCION[item],
                "texto": TEXTOS_INTENCION[item],
            }
            for item in IntencionSolicitud
        ],
        "sintomas": sintomas,
        "razones": {
            IntencionSolicitud.arreglar.value: sintomas,
            IntencionSolicitud.diagnosticar.value: sintomas,
            IntencionSolicitud.instalar.value: _guia_instalar(),
            IntencionSolicitud.asesoria.value: _guia_asesoria(),
        },
    }


def categoria_conocida(nombre: str) -> bool:
    return nombre.casefold() in {item.casefold() for item in CATEGORIAS_SERVICIO}
