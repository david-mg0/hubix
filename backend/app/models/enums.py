from enum import Enum


class TipoCuenta(str, Enum):
    cliente = "cliente"
    proveedor = "proveedor"
    empresa = "empresa"
    negocio = "negocio"
    administrador = "administrador"


class FuncionProveedor(str, Enum):
    administrativo = "administrativo"
    tecnico = "tecnico"
    administrativo_campo = "administrativo_campo"


class TipoPerfilCliente(str, Enum):
    persona = "persona"
    empresa = "empresa"


class TipoPerfilProveedor(str, Enum):
    persona = "persona"
    empresa = "empresa"


class EstadoEquipoComputo(str, Enum):
    activo = "activo"
    en_mantenimiento = "en_mantenimiento"
    inactivo = "inactivo"


class TipoEquipoComputo(str, Enum):
    laptop = "laptop"
    desktop = "desktop"
    impresora = "impresora"
    red = "red"
    otro = "otro"


class ModalidadServicio(str, Enum):
    en_sitio = "en_sitio"
    remoto = "remoto"


class SintomaSolicitud(str, Enum):
    no_enciende = "no_enciende"
    lento = "lento"
    sin_internet = "sin_internet"
    error_pantalla = "error_pantalla"
    virus = "virus"
    no_seguro = "no_seguro"


class IntencionSolicitud(str, Enum):
    arreglar = "arreglar"
    diagnosticar = "diagnosticar"
    instalar = "instalar"
    asesoria = "asesoria"


class RazonInstalar(str, Enum):
    red = "red"
    camaras = "camaras"
    software = "software"
    pos = "pos"
    otro = "otro"


class RazonAsesoria(str, Enum):
    compras = "compras"
    seguridad = "seguridad"
    respaldos = "respaldos"
    red = "red"
    otro = "otro"


ETIQUETAS_TIPO_EQUIPO: dict[TipoEquipoComputo, str] = {
    TipoEquipoComputo.laptop: "Laptop",
    TipoEquipoComputo.desktop: "Escritorio",
    TipoEquipoComputo.impresora: "Impresora",
    TipoEquipoComputo.red: "Red",
    TipoEquipoComputo.otro: "Otro",
}


ETIQUETAS_MODALIDAD: dict[ModalidadServicio, str] = {
    ModalidadServicio.en_sitio: "En sitio",
    ModalidadServicio.remoto: "Remoto",
}


ETIQUETAS_SINTOMA: dict[SintomaSolicitud, str] = {
    SintomaSolicitud.no_enciende: "No enciende",
    SintomaSolicitud.lento: "Va lento",
    SintomaSolicitud.sin_internet: "No hay internet",
    SintomaSolicitud.error_pantalla: "Error en pantalla",
    SintomaSolicitud.virus: "Virus o amenaza",
    SintomaSolicitud.no_seguro: "No estoy seguro",
}

ETIQUETAS_INTENCION: dict[IntencionSolicitud, str] = {
    IntencionSolicitud.arreglar: "Que lo revisen y lo dejen funcionando",
    IntencionSolicitud.diagnosticar: "Solo diagnóstico",
    IntencionSolicitud.instalar: "Instalar o configurar algo nuevo",
    IntencionSolicitud.asesoria: "Asesoría",
}

TEXTOS_INTENCION: dict[IntencionSolicitud, str] = {
    IntencionSolicitud.arreglar: "Hay un equipo o un sistema que ya no trabaja bien.",
    IntencionSolicitud.diagnosticar: "Que me digan qué tiene, sin compromiso de reparación.",
    IntencionSolicitud.instalar: "Aún no está; red, cámaras, Windows, punto de venta, etc.",
    IntencionSolicitud.asesoria: "Orientación (qué comprar, cómo dejar la red o los respaldos). Sin visita de reparación.",
}

ETIQUETAS_RAZON_INSTALAR: dict[RazonInstalar, str] = {
    RazonInstalar.red: "Red",
    RazonInstalar.camaras: "Cámaras",
    RazonInstalar.software: "Software",
    RazonInstalar.pos: "Punto de venta",
    RazonInstalar.otro: "Otra instalación",
}

ETIQUETAS_RAZON_ASESORIA: dict[RazonAsesoria, str] = {
    RazonAsesoria.compras: "Compras",
    RazonAsesoria.seguridad: "Seguridad",
    RazonAsesoria.respaldos: "Respaldos",
    RazonAsesoria.red: "Red",
    RazonAsesoria.otro: "Otra asesoría",
}

PLAZOS_INICIO_HORAS = (24, 48, 72)


class EstadoSolicitud(str, Enum):
    abierta = "abierta"
    asignada = "asignada"
    cancelada = "cancelada"
    cerrada = "cerrada"


class EstadoParticipacion(str, Enum):
    pendiente = "pendiente"
    rechazada = "rechazada"
    aceptada = "aceptada"
    vencida = "vencida"
    retirada = "retirada"
    cotizada = "cotizada"


class EstadoCotizacion(str, Enum):
    enviada = "enviada"
    aceptada = "aceptada"
    rechazada = "rechazada"
    descartada = "descartada"


class EstadoServicio(str, Enum):
    pendiente = "pendiente"
    en_curso = "en_curso"
    pendiente_historial = "pendiente_historial"
    cerrado = "cerrado"
    cancelado = "cancelado"


class TipoHistorial(str, Enum):
    diagnostico = "diagnostico"
    mantenimiento = "mantenimiento"
    cambio_de_pieza = "cambio_de_pieza"
    instalacion = "instalacion"
    asesoria = "asesoria"
    otro_servicio = "otro_servicio"


ETIQUETAS_TIPO_HISTORIAL: dict[TipoHistorial, str] = {
    TipoHistorial.diagnostico: "Diagnóstico",
    TipoHistorial.mantenimiento: "Mantenimiento",
    TipoHistorial.cambio_de_pieza: "Cambio de pieza",
    TipoHistorial.instalacion: "Instalación",
    TipoHistorial.asesoria: "Asesoría",
    TipoHistorial.otro_servicio: "Otro servicio",
}


def etiqueta_tipo_historial(tipo: TipoHistorial | str) -> str:
    clave = TipoHistorial(tipo) if not isinstance(tipo, TipoHistorial) else tipo
    return ETIQUETAS_TIPO_HISTORIAL[clave]


def tipo_informe_sugerido(intencion: str | None) -> TipoHistorial:
    if intencion == IntencionSolicitud.diagnosticar.value or intencion == IntencionSolicitud.diagnosticar:
        return TipoHistorial.diagnostico
    if intencion == IntencionSolicitud.instalar.value or intencion == IntencionSolicitud.instalar:
        return TipoHistorial.instalacion
    if intencion == IntencionSolicitud.asesoria.value or intencion == IntencionSolicitud.asesoria:
        return TipoHistorial.asesoria
    return TipoHistorial.mantenimiento


class LadoCalificacion(str, Enum):
    cliente = "cliente"
    proveedor = "proveedor"


class EstadoReclamacion(str, Enum):
    abierta = "abierta"
    cerrada = "cerrada"


class CategoriaReclamacion(str, Enum):
    sin_iniciar = "sin_iniciar"
    informe_pendiente = "informe_pendiente"
    estancado_en_curso = "estancado_en_curso"
    alcance_distinto = "alcance_distinto"
    impedimento_ejecucion = "impedimento_ejecucion"
    cancelacion_servicio = "cancelacion_servicio"


class TipoMarca(str, Enum):
    advertencia = "advertencia"
    sancion = "sancion"


class CodigoMarca(str, Enum):
    reiteracion_vencimiento_24h = "reiteracion_vencimiento_24h"
    servicio_sin_iniciar = "servicio_sin_iniciar"
    informe_no_completado = "informe_no_completado"
    cancelacion_reiterada_servicio = "cancelacion_reiterada_servicio"
    uso_indebido_reclamacion = "uso_indebido_reclamacion"
    alcance_distinto_solicitud = "alcance_distinto_solicitud"


ETIQUETAS_CODIGO_MARCA: dict[CodigoMarca, str] = {
    CodigoMarca.reiteracion_vencimiento_24h: "Reiteración de vencimientos sin cotizar",
    CodigoMarca.servicio_sin_iniciar: "Servicio asignado sin iniciar",
    CodigoMarca.informe_no_completado: "Informe de servicio no completado",
    CodigoMarca.cancelacion_reiterada_servicio: "Cancelación reiterada de servicio",
    CodigoMarca.uso_indebido_reclamacion: "Uso indebido de reclamación",
    CodigoMarca.alcance_distinto_solicitud: "El trabajo pedido no corresponde a la solicitud",
}

# `proveedor` queda en el enumerado de Python por código previo; el esquema
# vigente es empresa | negocio (ADR-044). Las marcas aplican a ambos.
_SOLO_PROVEEDOR = frozenset({TipoCuenta.proveedor, TipoCuenta.empresa, TipoCuenta.negocio})
_SOLO_CLIENTE = frozenset({TipoCuenta.cliente})
_CLIENTE_Y_PROVEEDOR = frozenset(
    {TipoCuenta.cliente, TipoCuenta.proveedor, TipoCuenta.empresa, TipoCuenta.negocio}
)

PERFILES_CODIGO_MARCA: dict[CodigoMarca, frozenset[TipoCuenta]] = {
    CodigoMarca.reiteracion_vencimiento_24h: _SOLO_PROVEEDOR,
    CodigoMarca.servicio_sin_iniciar: _SOLO_PROVEEDOR,
    CodigoMarca.informe_no_completado: _SOLO_PROVEEDOR,
    CodigoMarca.cancelacion_reiterada_servicio: _CLIENTE_Y_PROVEEDOR,
    CodigoMarca.uso_indebido_reclamacion: _CLIENTE_Y_PROVEEDOR,
    CodigoMarca.alcance_distinto_solicitud: _SOLO_CLIENTE,
}


def etiqueta_codigo_marca(codigo: CodigoMarca) -> str:
    return ETIQUETAS_CODIGO_MARCA[codigo]


def codigo_marca_aplica(codigo: CodigoMarca, tipo_cuenta: TipoCuenta) -> bool:
    return tipo_cuenta in PERFILES_CODIGO_MARCA[codigo]


ETIQUETAS_CATEGORIA_RECLAMACION: dict[CategoriaReclamacion, str] = {
    CategoriaReclamacion.sin_iniciar: "Servicio asignado sin iniciar",
    CategoriaReclamacion.informe_pendiente: "Informe de servicio no completado",
    CategoriaReclamacion.estancado_en_curso: "Servicio en curso sin avanzar",
    CategoriaReclamacion.alcance_distinto: "El trabajo pedido no corresponde a la solicitud",
    CategoriaReclamacion.impedimento_ejecucion: "Impedimento para realizar el servicio",
    CategoriaReclamacion.cancelacion_servicio: "Cancelación del servicio",
}


def etiqueta_categoria_reclamacion(categoria: CategoriaReclamacion) -> str:
    return ETIQUETAS_CATEGORIA_RECLAMACION[categoria]


def estado_servicio_publico(estado: EstadoServicio) -> str:
    if estado == EstadoServicio.pendiente_historial:
        return "pendiente_informe"
    return estado.value


CODIGOS_MARCA_DEL_CASO = frozenset(
    {
        CodigoMarca.servicio_sin_iniciar,
        CodigoMarca.informe_no_completado,
        CodigoMarca.cancelacion_reiterada_servicio,
        CodigoMarca.uso_indebido_reclamacion,
        CodigoMarca.alcance_distinto_solicitud,
    }
)
